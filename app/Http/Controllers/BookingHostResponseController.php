<?php

namespace App\Http\Controllers;

use App\Models\BookingCheckout as Checkout;
use App\Services\BookingAuthorizations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;

class BookingHostResponseController extends Controller
{
    public function show(Request $request, Checkout $checkout)
    {
        abort_unless(URL::hasCorrectSignature($request), 403);
        $bookings = $checkout->bookings()->orderBy('start_time')->get();
        $first = $bookings->first();
        $timezone = $first?->timezone ?? 'America/Toronto';

        return Inertia::render('BookingHostResponse', [
            'listing' => $checkout->spot?->title,
            'status' => $checkout->status,
            'canRespond' => $checkout->status === Checkout::PENDING_HOST && $checkout->expires_at->isFuture()
                && $checkout->expires_at->timestamp === (int) $request->query('expires'),
            'deadline' => $checkout->expires_at->timezone($timezone)->format('M j, g:i a T'),
            'spaces' => $first?->spaces_count,
            'periods' => $bookings->map(fn ($booking) => [
                'start' => $checkout->starts_on_confirmation && $checkout->status !== Checkout::CONFIRMED
                    ? 'After confirmation' : $booking->start_time->timezone($timezone)->format('M j, Y, g:i a T'),
                'end' => $checkout->last_parking_date
                    ? $checkout->last_parking_date->format('M j, Y').' (through end of day)'
                    : $booking->end_time->timezone($timezone)->format('M j, Y, g:i a T'),
            ]),
            'responseUrl' => $request->fullUrl(),
        ])->toResponse($request)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Checkout $checkout, BookingAuthorizations $authorizations)
    {
        abort_unless(URL::hasCorrectSignature($request), 403);
        $data = $request->validate(['decision' => 'required|in:yes,no']);

        try {
            $authorizations->respond($checkout, $data['decision'] === 'yes', (int) $request->query('expires'));
        } catch (ApiErrorException $e) {
            report($e);
        }

        return redirect()->to($request->fullUrl(), 303);
    }
}
