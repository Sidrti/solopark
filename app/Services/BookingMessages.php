<?php

namespace App\Services;

use App\Models\BookingCheckout as Checkout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class BookingMessages
{
    public function __construct(private BrevoService $brevo) {}

    public function send(Checkout $checkout, ?string $failedMessageId = null): void
    {
        DB::transaction(function () use ($checkout, $failedMessageId) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            if ($checkout->status === Checkout::PENDING_HOST && $checkout->expires_at->isFuture()) {
                if ($failedMessageId !== null && ($checkout->sms_message_id === $failedMessageId || $failedMessageId === '0')) {
                    $checkout->sms_failed = true;
                }

                $this->requestHostResponse($checkout);
            } elseif ($checkout->authorized_at && in_array($checkout->status, [Checkout::CONFIRMED, Checkout::CANCELLED], true)) {
                $this->sendOutcome($checkout);
            }

            $checkout->save();
        });
    }

    public function checkSmsDelivery(Checkout $checkout): void
    {
        $recipient = $this->hostSmsRecipient($checkout);

        if ($recipient !== null && $this->brevo->smsDeliveryFailed($recipient, $checkout->sms_message_id)) {
            $this->send($checkout, $checkout->sms_message_id);
        }
    }

    private function requestHostResponse(Checkout $checkout): void
    {
        $link = URL::temporarySignedRoute('bookings.host-response', $checkout->expires_at, ['checkout' => $checkout->id]);
        if (! $checkout->sms_message_id && ! $checkout->sms_failed) {
            $phone = $this->hostSmsRecipient($checkout);
            if ($phone !== null) {
                $callback = URL::temporarySignedRoute('webhooks.brevo-booking-sms', $checkout->expires_at, ['checkout' => $checkout->id]);
                $checkout->sms_message_id = $this->brevo->sendSms($phone, "SoloPark: Is your parking spot available for a new reservation? Review the dates and respond: {$link}", $callback);
            }

            $checkout->sms_failed = ! $checkout->sms_message_id;
        }

        if (($checkout->sms_failed || $checkout->host_resend_at) && ! $checkout->host_emailed_at && $checkout->host && $this->brevo->sendEmail(
            $checkout->host->email,
            'Is your parking spot available? - SoloPark',
            view('emails.booking-host-response', ['checkout' => $checkout, 'link' => $link])->render(),
        )) {
            $checkout->host_emailed_at = now();
        }
    }

    private function hostSmsRecipient(Checkout $checkout): ?string
    {
        $testRecipient = trim((string) config('services.brevo.local_sms_recipient'));
        if (app()->environment('local') && $testRecipient !== '') {
            $phone = preg_replace('/[\s()+-]/', '', $testRecipient);

            return preg_match('/^91[6-9]\d{9}$/D', $phone) ? $phone : null;
        }

        $phone = preg_replace('/\D/', '', $checkout->spot?->contact_number ?? '');
        if (strlen($phone) === 10) {
            $phone = '1'.$phone;
        }

        return strlen($phone) === 11 && str_starts_with($phone, '1') ? $phone : null;
    }

    private function sendOutcome(Checkout $checkout): void
    {
        $confirmed = $checkout->status === Checkout::CONFIRMED;
        $booking = $checkout->bookings()->with(['user', 'spot.user', 'vehicle'])->orderBy('start_time')->first();
        $booking?->setRelation('checkout', $checkout);

        if (! $checkout->driver_emailed_at && (! $checkout->driver || $this->brevo->sendEmail(
            $checkout->driver->email,
            $confirmed ? 'Reservation confirmed - SoloPark' : 'Parking reservation cancelled - SoloPark',
            view('emails.booking-payment-outcome', compact('checkout', 'booking', 'confirmed'))->render(),
        ))) {
            $checkout->driver_emailed_at = now();
        }

        if ($confirmed && ! $checkout->host_receipt_emailed_at && (! $booking?->spot || ! $checkout->host || $this->brevo->sendEmail(
            $checkout->host->email,
            'New reservation for your listing - SoloPark',
            view('emails.new_booking_alert', compact('booking'))->render(),
        ))) {
            $checkout->host_receipt_emailed_at = now();
        }
    }
}
