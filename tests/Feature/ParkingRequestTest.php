<?php

namespace Tests\Feature;

use App\Models\ParkingRequest;
use App\Models\User;
use App\Services\BrevoService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use SendinBlue\Client\Api\TransactionalEmailsApi;
use Tests\TestCase;

class ParkingRequestTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return ['location' => 'M5V 2T6', 'parking_type' => 'overnight', 'vehicle_type' => 'SUV', 'start_date' => '2026-11-01',
            'start_time' => '18:00', 'timezone' => 'America/Toronto', 'budget' => null,
            'name' => 'Test Driver', 'email' => 'driver@example.com', 'phone' => '+1 416 555 1234'];
    }

    public function test_request_sends_admin_email_without_booking(): void
    {
        $brevo = $this->mock(BrevoService::class);
        $brevo->shouldReceive('sendEmail')->once()->ordered()
            ->withArgs(fn ($to, $subject, $html) => $to === config('parking.requests_email')
                && str_contains($html, 'M5V 2T6') && str_contains($html, 'Asia/Calcutta')
                && str_contains($html, 'Unverified'))
            ->andReturn(true);
        $setupUrl = null;
        $brevo->shouldReceive('sendEmail')->once()->ordered()
            ->withArgs(function ($to, $subject, $html) use (&$setupUrl) {
                preg_match('/href="([^"]+)"/', $html, $matches);
                $setupUrl = html_entity_decode($matches[1]);

                return $to === 'driver@example.com' && str_contains($html, 'Verify email and set password');
            })->andReturn(true);

        $this->post(route('parking-requests.store'), array_replace($this->payload(), ['timezone' => 'Asia/Calcutta']))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $user = User::sole();
        $this->assertTrue($user->parking_setup_pending);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame($user->id, ParkingRequest::sole()->user_id);
        $this->assertDatabaseCount('bookings', 0);
        $this->assertGuest();

        $this->withoutVite()->get($setupUrl)->assertOk()->assertInertia(fn ($page) => $page
            ->component('Auth/ParkingAccountSetup')->where('setupUrl', $setupUrl));
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $password = ['password' => 'Example-password-472', 'password_confirmation' => 'Example-password-472'];
        $this->from(route('terms'))->post($setupUrl, $password)->assertRedirect($setupUrl)->assertSessionHasErrors('terms');
        $this->from($setupUrl)->post($setupUrl.'&unexpected=1', $password + ['terms' => true])
            ->assertRedirect(route('parking-account.link'));

        $this->post($setupUrl, $password + ['terms' => true])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->parking_setup_pending);
        $this->assertTrue(Hash::check($password['password'], $user->password));

        $this->post(route('logout'));
        $this->post($setupUrl, $password + ['terms' => true])->assertRedirect(route('parking-account.link'));
        $this->assertGuest();
    }

    public function test_email_failure_does_not_report_success(): void
    {
        $payload = $this->payload() + ['submission_id' => (string) Str::uuid()];
        $brevo = $this->mock(BrevoService::class);
        $brevo->shouldReceive('sendEmail')->twice()->with(config('parking.requests_email'), 'New parking request - Solo Park', \Mockery::type('string'))
            ->andReturn(false, true);
        $brevo->shouldReceive('sendEmail')->once()->with('driver@example.com', 'Finish setting up your SoloPark account', \Mockery::type('string'))
            ->andReturn(true);

        $this->post(route('parking-requests.store'), $payload)->assertSessionHasErrors('submission')->assertSessionMissing('success');
        $this->post(route('parking-requests.store'), $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseCount('parking_requests', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_missing_contact_details_are_rejected(): void
    {
        $this->mock(BrevoService::class)->shouldNotReceive('sendEmail');
        $this->post(route('parking-requests.store'), [])->assertSessionHasErrors(['location', 'name', 'email', 'phone']);
    }

    public function test_vehicle_type_is_required(): void
    {
        $this->mock(BrevoService::class)->shouldNotReceive('sendEmail');
        $this->post(route('parking-requests.store'), array_replace($this->payload(), ['vehicle_type' => '']))
            ->assertSessionHasErrors('vehicle_type');
    }

    public function test_invalid_timezone_is_rejected(): void
    {
        $this->mock(BrevoService::class)->shouldNotReceive('sendEmail');
        $this->post(route('parking-requests.store'), array_replace($this->payload(), ['timezone' => 'Asia/Invalid']))
            ->assertSessionHasErrors('timezone');
        $this->assertDatabaseCount('parking_requests', 0);
    }

    public function test_local_request_succeeds_without_sending_brevo_email(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->instance('env', 'local');
        $api = $this->mock(TransactionalEmailsApi::class);
        $api->shouldNotReceive('sendTransacEmail');
        $this->instance(BrevoService::class, new class ($api) extends BrevoService
        {
            public function __construct(TransactionalEmailsApi $api)
            {
                $this->apiInstance = $api;
            }
        });

        $this->post(route('parking-requests.store'), $this->payload())
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseCount('parking_requests', 1);
    }

    public function test_existing_account_is_kept_and_receives_a_request_confirmation(): void
    {
        $user = User::factory()->create(['email' => 'driver@example.com']);
        $passwordHash = $user->password;
        $brevo = $this->mock(BrevoService::class);
        $brevo->shouldReceive('sendEmail')->once()->with(config('parking.requests_email'), 'New parking request - Solo Park', \Mockery::type('string'))->andReturn(true);
        $brevo->shouldReceive('sendEmail')->once()->with($user->email, 'We received your SoloPark parking request', \Mockery::type('string'))->andReturn(true);

        $this->post(route('parking-requests.store'), array_replace($this->payload(), ['email' => 'DRIVER@example.com']))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($passwordHash, $user->fresh()->password);
        $this->assertFalse($user->fresh()->parking_setup_pending);
        $this->assertNull(ParkingRequest::sole()->user_id);
        $this->assertGuest();
    }

    public function test_expired_link_can_be_replaced_for_a_pending_account(): void
    {
        $user = User::factory()->unverified()->create();
        $user->forceFill(['parking_setup_pending' => true])->save();
        $params = ['user' => $user->id, 'email_hash' => hash('sha256', $user->email)];
        $expiredUrl = URL::temporarySignedRoute('parking-account.setup', now()->subMinute(), $params);

        $this->withoutVite()->get($expiredUrl)->assertInertia(fn ($page) => $page
            ->where('invalidLink', true)->where('setupUrl', null));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');

        $this->mock(BrevoService::class)->shouldReceive('sendEmail')->once()
            ->with($user->email, 'Finish setting up your SoloPark account', \Mockery::type('string'))->andReturn(true);
        $this->from(route('parking-account.link'))->post(route('parking-account.resend'), ['email' => $user->email])
            ->assertRedirect(route('parking-account.link'))->assertSessionHas('status');
    }

    public function test_verified_signed_in_driver_uses_their_account_and_team_receives_request_even_if_driver_email_fails(): void
    {
        $user = User::factory()->create();
        $brevo = $this->mock(BrevoService::class);
        $brevo->shouldReceive('sendEmail')->once()
            ->withArgs(fn ($to, $subject, $html) => $to === config('parking.requests_email')
                && str_contains($html, $user->email) && str_contains($html, '<dd>Verified</dd>'))
            ->andReturn(true);
        $brevo->shouldReceive('sendEmail')->once()
            ->with($user->email, 'We received your SoloPark parking request', \Mockery::type('string'))->andReturn(false);

        $this->actingAs($user)->post(route('parking-requests.store'), $this->payload())
            ->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionHas('parkingDriverEmailSent', false);
        $this->assertSame($user->id, ParkingRequest::sole()->user_id);
        $this->assertDatabaseCount('users', 1);
    }
}
