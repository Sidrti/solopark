<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingCheckout as Checkout;
use App\Models\ParkingSpot;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\PaymentIntent;

class BookingAuthorizations
{
    public function __construct(
        private BookingPrice $pricing,
        private BookingPayments $payments,
        private BookingMessages $messages,
    ) {}

    public function prepare(User $driver, ParkingSpot $spot, array $data): PaymentIntent
    {
        $checkout = DB::transaction(function () use ($driver, $spot, $data) {
            $checkout = Checkout::find($data['checkout_id']);
            if ($checkout) {
                abort_unless($checkout->user_id === $driver->id && $checkout->parking_spot_id === $spot->id, 404);
                return $checkout;
            }

            abort_unless($spot->is_active && $spot->is_approved && ! $spot->dummy, 404);
            [$price, $periods, $startsOnConfirmation] = $this->pricing->quote($spot, $data);
            $cents = (int) round($price['total_price'] * 100);
            if ($cents < 50 || $cents !== (int) $data['amount_cents']) {
                throw ValidationException::withMessages(['amount' => 'The displayed price is no longer available. Reload the checkout for an updated price.']);
            }

            $checkout = Checkout::create([
                'id' => $data['checkout_id'],
                'user_id' => $driver->id,
                'parking_spot_id' => $spot->id,
                'host_id' => $spot->user_id,
                'amount_cents' => $cents,
                'session_count' => count($periods),
                'starts_on_confirmation' => $startsOnConfirmation,
                'last_parking_date' => $data['type'] === 'monthly' ? $data['endDate'] : null,
                'status' => Checkout::AWAITING_PAYMENT,
                'expires_at' => now()->addMinutes(15)->min($periods[0][$startsOnConfirmation ? 1 : 0]),
            ]);

            $this->createBookings($checkout, $data, $price, $periods);

            return $checkout;
        });

        return DB::transaction(function () use ($checkout) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            abort_unless(in_array($checkout->status, [Checkout::AWAITING_PAYMENT, Checkout::PENDING_HOST, Checkout::CAPTURE_PENDING, Checkout::CONFIRMED], true)
                && ($checkout->status !== Checkout::AWAITING_PAYMENT || $checkout->expires_at->isFuture()), 409, 'This checkout has ended.');

            if ($checkout->payment_intent_id) {
                return $this->payments->retrieve($checkout);
            }

            $intent = $this->payments->create($checkout);
            $checkout->update(['payment_intent_id' => $intent->id]);
            $checkout->bookings()->update(['payment_intent_id' => $intent->id]);

            return $intent;
        });
    }

    public function sync(Checkout $checkout): Checkout
    {
        DB::transaction(function () use ($checkout) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            if (! in_array($checkout->status, [Checkout::AWAITING_PAYMENT, Checkout::PENDING_HOST], true)) {
                return;
            }

            $intent = $checkout->payment_intent_id ? $this->payments->retrieve($checkout) : null;
            if ($intent?->status === 'canceled') {
                $this->finish($checkout, false);
            } elseif ($checkout->status === Checkout::AWAITING_PAYMENT && $intent?->status === 'requires_capture') {
                $this->hold($checkout, $intent);
            } elseif (! ($checkout->hold_expires_at ?? $checkout->expires_at)->isFuture()) {
                $this->release($checkout, 'expired');
            }
        });

        return $this->process($checkout);
    }

    public function respond(Checkout $checkout, bool $available, int $linkExpiresAt): Checkout
    {
        DB::transaction(function () use ($checkout, $available, $linkExpiresAt) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            if ($checkout->status !== Checkout::PENDING_HOST) {
                return;
            }

            if (! ($checkout->hold_expires_at ?? $checkout->expires_at)->isFuture()) {
                $this->release($checkout, 'expired');
            } elseif ($checkout->expires_at->timestamp !== $linkExpiresAt || ! $checkout->expires_at->isFuture()) {
                return;
            } elseif (! $available) {
                $this->release($checkout, 'declined');
            } elseif (! $this->canConfirm($checkout)) {
                $this->release($checkout, 'unavailable');
            } else {
                $checkout->update(['status' => Checkout::CAPTURE_PENDING]);
            }
        });

        return $this->process($checkout);
    }

    public function cancelPending(Checkout $checkout): Checkout
    {
        DB::transaction(function () use ($checkout) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            if ($checkout->status !== Checkout::PENDING_HOST) {
                throw ValidationException::withMessages(['cancellation' => 'This request is no longer awaiting host confirmation. Refresh to see its current status.']);
            }
            $this->release($checkout, 'driver_cancelled');
        });

        return $this->process($checkout);
    }

    public function resendHostRequest(Checkout $checkout): ?Checkout
    {
        $reopened = DB::transaction(function () use ($checkout): bool {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            if (! $checkout->canResendHostRequest() || ! $this->canConfirm($checkout)) {
                return false;
            }

            $intent = $this->payments->retrieve($checkout);
            if ($intent->status === 'canceled') {
                $this->finish($checkout, false);
            }

            if ($intent->status !== 'requires_capture' || $intent->currency !== 'cad'
                || $intent->amount_capturable !== $checkout->amount_cents || ! $checkout->hold_expires_at->isFuture()) {
                return false;
            }

            $checkout->update([
                'expires_at' => now()->addMinutes(config('parking.host_response_minutes'))->min($checkout->hold_expires_at),
                'host_resend_at' => now(),
                'sms_message_id' => null,
                'sms_failed' => false,
                'host_emailed_at' => null,
            ]);

            return true;
        });

        return $reopened ? $this->process($checkout)->refresh() : null;
    }

    private function canConfirm(Checkout $checkout): bool
    {
        $spot = $checkout->spot;

        return $checkout->user_id && $spot?->is_active && $spot->is_approved && ! $spot->dummy
            && $spot->user_id === $checkout->host_id
            && $checkout->bookings()->count() === $checkout->session_count;
    }

    private function hold(Checkout $checkout, PaymentIntent $intent): void
    {
        $charge = $intent->latest_charge ?? null;
        $checkout->authorized_at = isset($charge->created) ? Carbon::createFromTimestampUTC($charge->created) : now();
        $spot = ParkingSpot::lockForUpdate()->find($checkout->parking_spot_id);
        $bookings = $checkout->bookings()->orderBy('start_time')->get();
        $first = $bookings->first();

        if (! $checkout->expires_at->isFuture()) {
            $this->release($checkout, 'expired');
            return;
        }

        if (! $first || $bookings->count() !== $checkout->session_count || ! $checkout->user_id || ! $spot?->is_active || ! $spot->is_approved || $spot->user_id !== $checkout->host_id
            || $intent->capture_method !== 'manual' || $intent->currency !== 'cad' || $intent->amount_capturable !== $checkout->amount_cents) {
            $this->release($checkout, 'unavailable');
            return;
        }

        foreach ($bookings as $booking) {
            $reserved = $spot->bookings()->whereNotIn('status', ['cancelled', Checkout::AWAITING_PAYMENT])
                ->where('start_time', '<', $booking->end_time)->where('end_time', '>', $booking->start_time)
                ->sum('spaces_count');

            if ($reserved + $booking->spaces_count > ($spot->total_spaces ?? 1)) {
                $this->release($checkout, 'unavailable');
                return;
            }
        }

        $holdExpiresAt = $checkout->authorized_at->addHours(24)
            ->min($checkout->starts_on_confirmation ? $first->end_time : $first->start_time);
        $captureBefore = $charge->payment_method_details->card->capture_before ?? null;
        if ($captureBefore !== null) {
            $holdExpiresAt = $holdExpiresAt->min(Carbon::createFromTimestampUTC($captureBefore));
        }

        if (! $holdExpiresAt->isFuture()) {
            $this->release($checkout, 'expired');
            return;
        }

        $checkout->status = Checkout::PENDING_HOST;
        $checkout->hold_expires_at = $holdExpiresAt;
        $checkout->expires_at = $checkout->authorized_at->addMinutes(config('parking.host_response_minutes'))->min($holdExpiresAt);
        $checkout->save();
        $checkout->bookings()->update(['status' => Checkout::PENDING_HOST]);
    }

    private function process(Checkout $checkout): Checkout
    {
        $checkout = DB::transaction(function () use ($checkout) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            if (! in_array($checkout->status, [Checkout::CAPTURE_PENDING, Checkout::RELEASE_PENDING], true)) {
                return $checkout;
            }

            if (! $checkout->payment_intent_id) {
                $this->finish($checkout, false);
                return $checkout;
            }

            $intent = $this->payments->retrieve($checkout);
            $capturedAt = null;
            if ($checkout->status === Checkout::CAPTURE_PENDING && $intent->status === 'requires_capture') {
                $first = $checkout->bookings()->orderBy('start_time')->first();
                if (! $first || $checkout->bookings()->count() !== $checkout->session_count) {
                    $this->release($checkout, 'unavailable');
                } elseif (($checkout->hold_expires_at && ! $checkout->hold_expires_at->isFuture())
                    || (! $checkout->starts_on_confirmation && $first->start_time->isPast())
                    || ($checkout->starts_on_confirmation && $first->end_time->isPast())) {
                    $this->release($checkout, 'expired');
                } else {
                    $intent = $this->payments->capture($checkout);
                    $capturedAt = now();
                }
            }

            if ($checkout->status === Checkout::RELEASE_PENDING && ! in_array($intent->status, ['canceled', 'succeeded'], true)) {
                $intent = $this->payments->cancel($checkout);
            }

            if ($intent->status === 'succeeded' && $checkout->status === Checkout::CAPTURE_PENDING
                && $intent->currency === 'cad' && $intent->amount_received === $checkout->amount_cents) {
                $checkout->paid_at ??= $capturedAt;
                $this->finish($checkout, true);
            } elseif ($intent->status === 'canceled') {
                $this->finish($checkout, false);
            }

            return $checkout;
        });

        $this->messages->send($checkout);

        return $checkout;
    }

    private function release(Checkout $checkout, string $reason): void
    {
        $checkout->update(['status' => Checkout::RELEASE_PENDING, 'release_reason' => $reason]);
    }

    private function finish(Checkout $checkout, bool $confirmed): void
    {
        $checkout->status = $confirmed ? Checkout::CONFIRMED : Checkout::CANCELLED;
        $checkout->save();
        if ($checkout->authorized_at) {
            $changes = ['status' => $checkout->status];
            if ($confirmed && $checkout->starts_on_confirmation) {
                $changes['start_time'] = now();
            }
            $checkout->bookings()->update($changes);
        }
    }

    private function createBookings(Checkout $checkout, array $data, array $price, array $periods): void
    {
        $count = count($periods);
        $bookings = [];
        foreach ($periods as $index => [$start, $end]) {
            $bookings[] = [
                'booking_checkout_id' => $checkout->id,
                'user_id' => $checkout->user_id,
                'parking_spot_id' => $checkout->parking_spot_id,
                'vehicle_id' => $data['vehicle_id'],
                'mobile_number' => $data['mobile_number'],
                'spaces_count' => $data['spaces_count'],
                'start_time' => $start,
                'end_time' => $end,
                'timezone' => $data['timezone'],
                'status' => Checkout::AWAITING_PAYMENT,
                'is_recurring' => $data['type'] === 'recurring',
                'recurring_group_id' => $data['type'] === 'recurring' ? $checkout->id : null,
                'subtotal' => $price['subtotal'] / $count,
                'service_fee' => $price['service_fee'] / $count,
                'tax' => $price['tax'] / $count,
                'gateway_fee' => $price['gateway_fee'] / $count,
                'total_price' => (intdiv($checkout->amount_cents, $count) + ($index < $checkout->amount_cents % $count ? 1 : 0)) / 100,
                'created_at' => $checkout->created_at,
                'updated_at' => $checkout->created_at,
            ];
        }

        foreach (array_chunk($bookings, 40) as $chunk) {
            Booking::insert($chunk);
        }
    }
}
