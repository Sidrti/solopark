<?php

namespace App\Services;

use App\Models\BookingCheckout;
use Stripe\PaymentIntent;
use Stripe\StripeClient;

class BookingPayments
{
    public function create(BookingCheckout $checkout): PaymentIntent
    {
        return $this->client()->paymentIntents->create([
            'amount' => $checkout->amount_cents,
            'currency' => 'cad',
            'capture_method' => 'manual',
            'payment_method_types' => ['card'],
            'metadata' => ['booking_checkout_id' => $checkout->id],
        ], ['idempotency_key' => 'booking-create-'.$checkout->id]);
    }

    public function retrieve(BookingCheckout $checkout): PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($checkout->payment_intent_id, ['expand' => ['latest_charge']]);
    }

    public function capture(BookingCheckout $checkout): PaymentIntent
    {
        return $this->client()->paymentIntents->capture($checkout->payment_intent_id, [
            'amount_to_capture' => $checkout->amount_cents,
        ], ['idempotency_key' => 'booking-capture-'.$checkout->id]);
    }

    public function cancel(BookingCheckout $checkout): PaymentIntent
    {
        return $this->client()->paymentIntents->cancel($checkout->payment_intent_id, [], [
            'idempotency_key' => 'booking-release-'.$checkout->id,
        ]);
    }

    private function client(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }
}
