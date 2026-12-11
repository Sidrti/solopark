<?php

namespace App\Console\Commands;

use App\Models\BookingCheckout as Checkout;
use App\Services\BookingAuthorizations;
use App\Services\BookingMessages;
use Illuminate\Console\Command;
use Throwable;

class ReconcileBookings extends Command
{
    protected $signature = 'bookings:reconcile';

    protected $description = 'Reconcile parking card holds, release expired requests, and retry booking notifications';

    public function handle(BookingAuthorizations $authorizations, BookingMessages $messages): void
    {
        Checkout::where(function ($query) {
            $query->whereIn('status', [Checkout::AWAITING_PAYMENT, Checkout::CAPTURE_PENDING, Checkout::RELEASE_PENDING])
                ->orWhere(fn ($pending) => $pending->where('status', Checkout::PENDING_HOST)
                    ->where(fn ($due) => $due->where('hold_expires_at', '<=', now())
                        ->orWhere(fn ($legacy) => $legacy->whereNull('hold_expires_at')->where('expires_at', '<=', now()))
                        ->orWhere(fn ($notification) => $notification->where('expires_at', '>', now())
                            ->whereNull('host_emailed_at')
                            ->where(fn ($delivery) => $delivery->whereNull('sms_message_id')
                                ->orWhere('sms_failed', true)->orWhereNotNull('host_resend_at')))))
                ->orWhere(fn ($finished) => $finished->whereNotNull('authorized_at')
                    ->whereIn('status', [Checkout::CONFIRMED, Checkout::CANCELLED])
                    ->where(fn ($email) => $email->whereNull('driver_emailed_at')
                        ->orWhere(fn ($host) => $host->where('status', Checkout::CONFIRMED)->whereNull('host_receipt_emailed_at'))));
        })->chunkById(100, function ($checkouts) use ($authorizations) {
            foreach ($checkouts as $checkout) {
                try {
                    $authorizations->sync($checkout);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        if (app()->environment('local')) {
            Checkout::where('status', Checkout::PENDING_HOST)->where('expires_at', '>', now())
                ->whereNotNull('sms_message_id')->where('sms_failed', false)->whereNull('host_emailed_at')
                ->chunkById(100, function ($checkouts) use ($messages) {
                    foreach ($checkouts as $checkout) {
                        try {
                            $messages->checkSmsDelivery($checkout);
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                });
        }
    }
}
