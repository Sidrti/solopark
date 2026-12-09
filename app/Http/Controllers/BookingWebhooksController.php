<?php

namespace App\Http\Controllers;

use App\Models\BookingCheckout as Checkout;
use App\Services\BookingAuthorizations;
use App\Services\BookingMessages;
use App\Services\BrevoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class BookingWebhooksController extends Controller
{
    public function stripe(Request $request, BookingAuthorizations $authorizations)
    {
        $secret = config('services.stripe.webhook_secret');
        abort_unless($secret, 404);

        try {
            $event = Webhook::constructEvent($request->getContent(), $request->header('Stripe-Signature', ''), $secret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            abort(400);
        }

        if (in_array($event->type, ['payment_intent.amount_capturable_updated', 'payment_intent.canceled', 'payment_intent.succeeded'], true)) {
            $checkout = Checkout::where('payment_intent_id', $event->data->object->id)->first();
            if ($checkout) {
                $checkout = $authorizations->sync($checkout);

                if ($event->type === 'payment_intent.succeeded' && $checkout->status === Checkout::CONFIRMED && is_int($event->created)) {
                    $paidAt = CarbonImmutable::createFromTimestampUTC($event->created);
                    Checkout::whereKey($checkout->id)->where('status', Checkout::CONFIRMED)
                        ->toBase()->update(['paid_at' => $paidAt]);
                }
            }
        }

        return response()->noContent();
    }

    public function brevoSms(Request $request, Checkout $checkout, BookingMessages $messages)
    {
        $messageId = $request->input('messageId');
        $status = $request->input('msg_status') ?? $request->input('event');
        if ((is_string($messageId) || is_int($messageId)) && BrevoService::isSmsFailureStatus($status)) {
            $messages->send($checkout, (string) $messageId);
        }

        return response()->noContent();
    }
}
