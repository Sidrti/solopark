<?php

namespace Tests\Feature;

use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Models\BookingCheckout as Checkout;
use App\Models\ParkingSpot;
use App\Models\User;
use App\Services\BookingPayments;
use App\Services\BrevoService;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\PaymentIntent;
use Tests\TestCase;

class BookingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private MockInterface $payments;
    private MockInterface $brevo;
    private User $driver;
    private User $host;
    private array $input;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->freezeTime();
        $this->payments = $this->mock(BookingPayments::class);
        $this->brevo = $this->mock(BrevoService::class);
        $this->driver = User::factory()->create();
        $this->host = User::factory()->create();
        $spot = ParkingSpot::create([
            'user_id' => $this->host->id, 'title' => 'Near the station', 'address' => '22 Private Lane',
            'city' => 'Toronto', 'parking_type' => 'Driveway', 'price_hourly' => 10,
            'price_daily' => 12, 'price_monthly' => 100, 'is_active' => true, 'is_approved' => true,
            'is_24_7' => true, 'contact_number' => '(416) 555-0123',
        ]);
        $vehicle = $this->driver->vehicles()->create(['license_plate' => 'TEST 123', 'make_model' => 'Test car']);
        $this->input = [
            'checkout_id' => (string) Str::uuid(), 'spot_id' => $spot->id, 'vehicle_id' => $vehicle->id,
            'mobile_number' => '(416) 555-0100', 'spaces_count' => 1, 'amount_cents' => 1300,
            'type' => 'one-time', 'timezone' => 'America/Toronto',
            'start_time' => now()->addHour()->toIso8601String(), 'end_time' => now()->addHours(2)->toIso8601String(),
        ];
    }

    public function test_host_approval_captures_once_and_reveals_the_address(): void
    {
        config(['services.brevo.local_sms_recipient' => '+91 98765 43210']);
        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $booking = $checkout->bookings()->sole();
        $this->get(route('bookings.show', $booking))->assertInertia(fn ($page) => $page
            ->where('booking.status', Checkout::PENDING_HOST)->where('booking.paid_at', null)
            ->where('spot.address', 'Toronto')->where('spot.owner', null));

        $this->post(route('logout'));
        $url = $this->hostLink($checkout);
        $this->get($url)->assertInertia(fn ($page) => $page->where('canRespond', true));
        $this->post($url.'&tampered=1', ['decision' => 'yes'])->assertForbidden();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);

        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('capture')->once()->andReturn($this->intent('succeeded'));
        $this->payments->shouldNotReceive('cancel');
        $this->expectConfirmationEmails();

        $this->post($url, ['decision' => 'yes'])->assertRedirect($url);
        $this->post($url, ['decision' => 'no'])->assertRedirect($url);
        $this->assertSame(Checkout::CONFIRMED, $checkout->fresh()->status);
        $this->actingAs($this->driver)->get(route('bookings.show', $booking))->assertInertia(fn ($page) => $page
            ->where('booking.status', Checkout::CONFIRMED)->where('booking.checkout_total', 13)
            ->where('booking.paid_at', now()->startOfSecond()->toISOString())
            ->where('spot.address', '22 Private Lane, Toronto'));

        config(['services.stripe.webhook_secret' => 'test-booking-secret']);
        $paidAt = now()->subSeconds(3)->startOfSecond();
        $body = json_encode([
            'type' => 'payment_intent.succeeded',
            'created' => $paidAt->timestamp,
            'data' => ['object' => ['id' => $checkout->payment_intent_id]],
        ]);
        $timestamp = time();
        $hash = hash_hmac('sha256', $timestamp.'.'.$body, config('services.stripe.webhook_secret'));
        $this->call('POST', '/webhooks/stripe/bookings', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$hash}"], $body)
            ->assertNoContent();
        $this->assertSame($paidAt->toISOString(), $checkout->fresh()->paid_at->toISOString());
    }

    public function test_local_host_sms_uses_the_configured_indian_recipient_and_sender(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->instance('env', 'local');
        config([
            'services.brevo.key' => 'test-key',
            'services.brevo.local_sms_recipient' => '+91 98765 43210',
            'services.brevo.local_sms_sender' => 'TESTIN',
        ]);
        URL::forceRootUrl('http://localhost:8010');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.brevo.com/v3/transactionalSMS/send' => Http::response(['messageId' => 123456], 201),
            'https://api.brevo.com/v3/transactionalSMS/statistics/events*' => Http::sequence()
                ->push(['events' => [
                    ['messageId' => '123456', 'event' => 'sent'],
                    ['messageId' => '123457', 'event' => 'hardBounce'],
                ]])->push(['events' => [['messageId' => '123456', 'event' => 'hardBounce']]]),
        ]);
        $this->brevo = $this->partialMock(BrevoService::class);
        $this->expectHostFallbackEmail();

        $checkout = $this->prepare();
        $this->authorize($checkout);

        Http::assertSent(fn ($request) => $request['recipient'] === '919876543210'
            && $request['sender'] === 'TESTIN'
            && str_contains($request['content'], 'http://localhost:8010/booking-response/')
            && ! isset($request['webUrl']));
        $this->assertSame('123456', $checkout->fresh()->sms_message_id);

        $this->artisan('bookings:reconcile')->assertSuccessful();
        $this->assertNull($checkout->fresh()->host_emailed_at);

        $this->artisan('bookings:reconcile')->assertSuccessful();
        $this->assertTrue($checkout->fresh()->sms_failed);
        $this->assertNotNull($checkout->fresh()->host_emailed_at);

        $this->artisan('bookings:reconcile')->assertSuccessful();
        Http::assertSentCount(3);
    }

    public function test_sms_rejection_falls_back_to_email_and_host_decline_releases_the_hold(): void
    {
        $checkout = $this->prepare();
        $this->expectSms(null);
        $this->expectHostFallbackEmail();
        $this->authorize($checkout);

        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('cancel')->once()->andReturn($this->intent('canceled'));
        $this->payments->shouldNotReceive('capture');
        $this->expectCancellationEmail();

        $this->post($this->hostLink($checkout), ['decision' => 'no'])->assertRedirect();
        $this->assertSame(Checkout::CANCELLED, $checkout->fresh()->status);
        $this->assertSame('declined', $checkout->fresh()->release_reason);
        $this->assertSame(Checkout::CANCELLED, $checkout->bookings()->sole()->status);
    }

    public function test_delivery_failure_callback_falls_back_to_email_once(): void
    {
        $checkout = $this->prepare();
        $callback = null;
        $this->brevo->shouldReceive('sendSms')->once()->andReturnUsing(function ($phone, $text, $url) use (&$callback) {
            $callback = $url;

            return '123456';
        });
        $this->authorize($checkout);

        $this->expectHostFallbackEmail();
        $payload = ['messageId' => 123456, 'msg_status' => 'hard_bounce'];
        $this->postJson($callback.'&invalid=1', $payload)->assertForbidden();
        $this->postJson($callback, ['messageId' => 987, 'msg_status' => 'hard_bounce'])->assertNoContent();
        $this->assertNull($checkout->fresh()->host_emailed_at);
        $this->postJson($callback, $payload)->assertNoContent();
        $this->postJson($callback, $payload)->assertNoContent();
        $this->assertNotNull($checkout->fresh()->host_emailed_at);
    }

    public function test_scheduler_releases_a_timed_out_request_and_a_late_yes_cannot_charge_it(): void
    {
        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $url = $this->hostLink($checkout);
        $this->assertTrue($checkout->fresh()->hold_expires_at->equalTo(now()->addHour()->startOfSecond()));
        $this->travel(61)->minutes();

        $this->payments->shouldReceive('retrieve')->twice()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('cancel')->once()->andReturn($this->intent('canceled'));
        $this->payments->shouldNotReceive('capture');
        $this->expectCancellationEmail();

        $this->artisan('bookings:reconcile')->assertSuccessful();
        $this->post($url, ['decision' => 'yes'])->assertRedirect();
        $this->assertSame('expired', $checkout->fresh()->release_reason);
        $this->assertSame(Checkout::CANCELLED, $checkout->fresh()->status);
    }

    public function test_overdue_request_can_be_resent_by_admin_and_accepted_before_the_hold_ends(): void
    {
        config(['parking.host_response_minutes' => 120]);
        $this->input['start_time'] = now()->addDays(2)->toIso8601String();
        $this->input['end_time'] = now()->addDays(2)->addHour()->toIso8601String();
        $checkout = $this->prepare();
        $booking = $checkout->bookings()->sole();
        $this->expectSms();
        $this->authorize($checkout);
        $oldLink = $this->hostLink($checkout);
        $initialDeadline = now()->addHours(2)->startOfSecond();
        $holdDeadline = now()->addHours(24)->startOfSecond();
        $this->assertTrue($checkout->fresh()->expires_at->equalTo($initialDeadline));
        $this->assertTrue($checkout->fresh()->hold_expires_at->equalTo($holdDeadline));

        $admin = User::factory()->create();
        config(['auth.admin_user_ids' => [(string) $admin->id]]);
        $action = TestAction::make('resendHostRequest')->table($booking);
        $this->actingAs($admin)->get('/admin/bookings')->assertOk();
        Livewire::test(ListBookings::class)->assertActionHidden($action);

        $this->travel(23)->hours();
        $this->artisan('bookings:reconcile')->assertSuccessful();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);
        $this->post($oldLink, ['decision' => 'yes'])->assertRedirect();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);

        $link = URL::temporarySignedRoute('bookings.host-response', $holdDeadline, ['checkout' => $checkout->id]);
        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->brevo->shouldReceive('sendSms')->once()
            ->withArgs(fn ($phone, $message) => $phone === '14165550123' && str_contains($message, $link))
            ->andReturn('987654');
        $this->brevo->shouldReceive('sendEmail')->once()
            ->withArgs(fn ($to, $subject, $html) => $to === $this->host->email && str_contains(html_entity_decode($html), $link))
            ->andReturn(true);
        Livewire::test(ListBookings::class)
            ->filterTable('host_response_overdue')
            ->assertCanSeeTableRecords([$booking])
            ->callAction($action)
            ->assertCanNotSeeTableRecords([$booking]);
        $this->assertTrue($checkout->fresh()->expires_at->equalTo($holdDeadline));

        $this->get($oldLink)->assertInertia(fn ($page) => $page->where('canRespond', false));
        $this->post($oldLink, ['decision' => 'yes'])->assertRedirect();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);
        $this->get($link)->assertInertia(fn ($page) => $page->where('canRespond', true));
        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('capture')->once()->andReturn($this->intent('succeeded'));
        $this->payments->shouldNotReceive('cancel');
        $this->expectConfirmationEmails();
        $this->post($link, ['decision' => 'yes'])->assertRedirect();
        $this->post($link, ['decision' => 'yes'])->assertRedirect();
        $this->assertSame(Checkout::CONFIRMED, $checkout->fresh()->status);
    }

    public function test_stripe_cutoff_limits_the_resend_window_and_releases_the_hold(): void
    {
        config(['parking.host_response_minutes' => 120]);
        $this->input['start_time'] = now()->addDays(2)->toIso8601String();
        $this->input['end_time'] = now()->addDays(2)->addHour()->toIso8601String();
        $checkout = $this->prepare();
        $intent = $this->intent('requires_capture');
        $cutoff = now()->addHours(3)->startOfSecond();
        $intent->latest_charge = \Stripe\Charge::constructFrom([
            'created' => now()->timestamp,
            'payment_method_details' => ['card' => ['capture_before' => $cutoff->timestamp]],
        ]);
        $this->payments->shouldReceive('retrieve')->once()->andReturn($intent);
        $this->expectSms();
        $this->post(route('bookings.store'), ['checkout_id' => $checkout->id])->assertRedirect();
        $this->assertTrue($checkout->fresh()->hold_expires_at->equalTo($cutoff));

        $this->travel(3)->hours();
        $this->assertFalse($checkout->fresh()->canResendHostRequest());
        $this->payments->shouldReceive('retrieve')->twice()->andReturn($intent);
        $this->payments->shouldReceive('cancel')->once()->andReturn($this->intent('canceled'));
        $this->payments->shouldNotReceive('capture');
        $this->expectCancellationEmail();
        $this->artisan('bookings:reconcile')->assertSuccessful();
        $this->assertSame(Checkout::CANCELLED, $checkout->fresh()->status);
    }

    public function test_scheduler_finishes_an_approved_payment_after_a_connection_error(): void
    {
        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $this->payments->shouldReceive('retrieve')->twice()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('capture')->once()->andThrow(new ApiConnectionException('Mocked Stripe timeout'));
        $this->payments->shouldReceive('capture')->once()->andReturn($this->intent('succeeded'));
        $this->expectConfirmationEmails();

        $this->post($this->hostLink($checkout), ['decision' => 'yes'])->assertRedirect();
        $this->assertSame(Checkout::CAPTURE_PENDING, $checkout->fresh()->status);
        $this->artisan('bookings:reconcile')->assertSuccessful();
        $this->assertSame(Checkout::CONFIRMED, $checkout->fresh()->status);
    }

    public function test_signed_stripe_event_starts_host_confirmation_without_a_browser_callback(): void
    {
        $checkout = $this->prepare();
        $this->expectSms();
        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        config(['services.stripe.webhook_secret' => 'test-booking-secret']);
        $body = json_encode(['type' => 'payment_intent.amount_capturable_updated', 'data' => ['object' => ['id' => $checkout->payment_intent_id]]]);
        $timestamp = time();
        $hash = hash_hmac('sha256', $timestamp.'.'.$body, config('services.stripe.webhook_secret'));
        $path = '/webhooks/stripe/bookings';

        $this->call('POST', $path, [], [], [], ['HTTP_STRIPE_SIGNATURE' => 'invalid'], $body)->assertBadRequest();
        $this->call('POST', $path, [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$hash}"], $body)->assertNoContent();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);
    }

    public function test_checkout_rejects_an_altered_price_and_someone_elses_vehicle(): void
    {
        $this->payments->shouldNotReceive('create');
        $this->actingAs($this->driver)->postJson(route('bookings.payment-intent'), array_replace($this->input, ['amount_cents' => 50]))
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->actingAs($this->host)->postJson(route('bookings.payment-intent'), $this->input)
            ->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->assertDatabaseCount('booking_checkouts', 0);
    }

    public function test_recurring_reservation_authorizes_and_confirms_all_sessions_together(): void
    {
        $start = now('America/Toronto')->addDays(2);
        $end = $start->copy()->addDay();
        $this->input = array_replace($this->input, [
            'type' => 'recurring', 'amount_cents' => 3100,
            'start_time' => null, 'end_time' => null,
            'startDate' => $start->toDateString(), 'endDate' => $end->toDateString(),
            'startTime' => '18:00', 'endTime' => '06:00', 'days' => $start->format('D').','.$end->format('D'),
        ]);
        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $this->assertSame(2, $checkout->bookings()->where('status', Checkout::PENDING_HOST)->count());
        $this->assertSame(31.0, (float) $checkout->bookings()->sum('total_price'));

        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('capture')->once()->andReturn($this->intent('succeeded'));
        $this->expectConfirmationEmails();
        $this->post($this->hostLink($checkout), ['decision' => 'yes'])->assertRedirect();
        $this->assertSame(2, $checkout->bookings()->where('status', Checkout::CONFIRMED)->count());
    }

    public function test_monthly_parking_starting_today_begins_after_confirmation(): void
    {
        $today = now('America/Toronto');
        $this->input = array_replace($this->input, [
            'type' => 'monthly', 'amount_cents' => 15200,
            'start_time' => null, 'end_time' => null,
            'startDate' => $today->toDateString(), 'endDate' => $today->copy()->addDays(30)->toDateString(),
        ]);

        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $this->assertTrue($checkout->fresh()->starts_on_confirmation);
        $this->travel(2)->minutes();

        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('capture')->once()->andReturn($this->intent('succeeded'));
        $this->expectConfirmationEmails();
        $this->post($this->hostLink($checkout), ['decision' => 'yes'])->assertRedirect();
        $this->assertSame(now()->toDateTimeString(), $checkout->bookings()->sole()->start_time->toDateTimeString());
    }

    public function test_monthly_link_retains_the_last_parking_date_across_daylight_saving_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 11:40:00', 'America/Toronto'));
        $range = ['type' => 'monthly', 'startDate' => '2026-12-12', 'endDate' => '2027-03-12'];
        $spot = $this->input['spot_id'];

        $this->get(route('spot-details', ['id' => $spot] + $range))->assertInertia(fn ($page) => $page
            ->where('startDate', '2026-12-12')->where('endDate', '2027-03-12')
            ->where('monthlyTimezone', 'America/Toronto'));
        $this->actingAs($this->driver)->get(route('spot-book', ['id' => $spot] + $range))->assertInertia(fn ($page) => $page
            ->where('startDate', '2026-12-12')->where('endDate', '2027-03-12')
            ->where('monthlyTimezone', 'America/Toronto'));

        $this->input = array_replace($this->input, $range, [
            'start_time' => null, 'end_time' => null, 'amount_cents' => 45400,
        ]);
        $checkout = $this->prepare();
        $booking = $checkout->bookings()->sole();
        $this->assertSame('2026-12-12 05:00:00', $booking->start_time->toDateTimeString());
        $this->assertSame('2027-03-13 05:00:00', $booking->end_time->toDateTimeString());
        $this->expectSms();
        $this->authorize($checkout);

        $this->get(route('bookings.show', $booking))->assertInertia(fn ($page) => $page
            ->where('booking.last_parking_date', '2027-03-12'));
        $this->get(route('bookings.history'))->assertInertia(fn ($page) => $page
            ->where('bookings.0.last_parking_date', '2027-03-12'));
        $this->get($this->hostLink($checkout))->assertInertia(fn ($page) => $page
            ->where('periods.0.end', 'Mar 12, 2027 (through end of day)'));
    }

    public function test_driver_can_cancel_pending_request_and_release_hold(): void
    {
        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $booking = $checkout->bookings()->sole();
        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->payments->shouldReceive('cancel')->once()->andReturn($this->intent('canceled'));
        $this->payments->shouldNotReceive('capture');
        $this->brevo->shouldReceive('sendEmail')->once()->andReturn(true);
        $this->actingAs($this->driver)->post(route('bookings.cancel', $booking))->assertRedirect();
        $this->assertSame(Checkout::CANCELLED, $checkout->fresh()->status);
        $this->assertSame('driver_cancelled', $checkout->fresh()->release_reason);
        $this->assertSame(Checkout::CANCELLED, $booking->fresh()->status);
    }

    public function test_another_driver_cannot_cancel_a_request(): void
    {
        $checkout = $this->prepare();
        $this->expectSms();
        $this->authorize($checkout);
        $this->actingAs(User::factory()->create())->post(route('bookings.cancel', $checkout->bookings()->sole()))->assertNotFound();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);
    }

    private function prepare(): Checkout
    {
        $this->payments->shouldReceive('create')->once()->andReturn($this->intent('requires_payment_method'));
        $this->actingAs($this->driver)->postJson(route('bookings.payment-intent'), $this->input)->assertOk();
        $checkout = Checkout::findOrFail($this->input['checkout_id']);
        $this->assertSame(Checkout::AWAITING_PAYMENT, $checkout->status);

        return $checkout;
    }

    private function authorize(Checkout $checkout): void
    {
        $this->payments->shouldReceive('retrieve')->once()->andReturn($this->intent('requires_capture'));
        $this->post(route('bookings.store'), ['checkout_id' => $checkout->id])->assertRedirect();
        $this->assertSame(Checkout::PENDING_HOST, $checkout->fresh()->status);
    }

    private function hostLink(Checkout $checkout): string
    {
        return URL::temporarySignedRoute('bookings.host-response', $checkout->fresh()->expires_at, ['checkout' => $checkout->id]);
    }

    private function intent(string $status): PaymentIntent
    {
        return PaymentIntent::constructFrom([
            'id' => 'pi_booking_test', 'client_secret' => 'pi_booking_test_secret_mock', 'status' => $status,
            'capture_method' => 'manual', 'currency' => 'cad',
            'amount_capturable' => $status === 'requires_capture' ? $this->input['amount_cents'] : 0,
            'amount_received' => $status === 'succeeded' ? $this->input['amount_cents'] : 0,
        ]);
    }

    private function expectSms(?string $messageId = '123456'): void
    {
        $this->brevo->shouldReceive('sendSms')->once()->withArgs(fn ($phone, $message, $callback) => $phone === '14165550123'
            && str_contains($message, '/booking-response/') && str_contains($callback, '/webhooks/brevo/booking-sms/'))->andReturn($messageId);
    }

    private function expectHostFallbackEmail(): void
    {
        $this->brevo->shouldReceive('sendEmail')->once()
            ->withArgs(fn ($to, $subject, $html) => $to === $this->host->email && str_contains($html, 'Review the parking dates and respond'))
            ->andReturn(true);
    }

    private function expectConfirmationEmails(): void
    {
        $amount = number_format($this->input['amount_cents'] / 100, 2);
        $this->brevo->shouldReceive('sendEmail')->once()
            ->withArgs(fn ($to, $subject, $html) => $to === $this->driver->email && str_contains($html, 'charged CA$'.$amount))->andReturn(true);
        $this->brevo->shouldReceive('sendEmail')->once()
            ->with($this->host->email, 'New reservation for your listing - SoloPark', \Mockery::type('string'))->andReturn(true);
    }

    private function expectCancellationEmail(): void
    {
        $this->brevo->shouldReceive('sendEmail')->once()
            ->withArgs(fn ($to, $subject, $html) => $to === $this->driver->email && str_contains($html, 'released the card authorization'))
            ->andReturn(true);
    }
}
