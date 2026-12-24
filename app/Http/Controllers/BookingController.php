<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingCheckout;
use App\Models\ParkingSpot;
use App\Services\BookingAuthorizations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;

class BookingController extends Controller
{
    public function history()
    {
        $bookings = Booking::where('user_id', Auth::id())
            ->where('status', '!=', BookingCheckout::AWAITING_PAYMENT)
            ->with(['spot.photos', 'vehicle', 'checkout'])
            ->latest()
            ->get()
            ->map(function ($booking) {
            $photos = $booking->spot->relationLoaded('photos') ? $booking->spot->getRelation('photos') : collect([]);
            $firstPhoto = $photos->first();
            $imageUrl = $firstPhoto ? asset('storage/' . $firstPhoto->image_path) : 'https://images.unsplash.com/photo-1506521781263-d8422e82f27a?q=80&w=400';

            return [
            'id' => $booking->id,
            'start_time' => $booking->start_time,
            'end_time' => $booking->end_time,
            'last_parking_date' => $booking->checkout?->last_parking_date?->toDateString(),
            'total_price' => (float) $booking->total_price,
            'status' => $booking->checkout?->status ?? $booking->status,
            'timezone' => $booking->timezone,
            'is_recurring' => $booking->is_recurring,
            'recurring_group_id' => $booking->recurring_group_id,
            'spaces_count' => (int) ($booking->spaces_count ?? 1),
            'spot' => [
            'id' => $booking->spot->id,
            'title' => ($booking->checkout?->status ?? $booking->status) === BookingCheckout::CONFIRMED ? $booking->spot->title : 'Parking reservation',
            'address' => ($booking->checkout?->status ?? $booking->status) === BookingCheckout::CONFIRMED ? $booking->spot->address : $booking->spot->city,
            'city' => $booking->spot->city,
            'image' => $imageUrl,
            ]
            ];
        });

        return Inertia::render('BookingHistory', [
            'bookings' => $bookings
        ]);
    }

    public function createPaymentIntent(Request $request, BookingAuthorizations $authorizations)
    {
        $data = $request->validate([
            'checkout_id' => 'required|uuid',
            'spot_id' => 'required|exists:parking_spots,id',
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->where('user_id', $request->user()->id)],
            'mobile_number' => 'required|string|max:20',
            'amount_cents' => 'required|integer|min:50',
            'spaces_count' => 'required|integer|min:1',
            'timezone' => 'required|timezone:all_with_bc',
            'type' => 'required|in:one-time,recurring,monthly',
            'start_time' => 'required_if:type,one-time|nullable|date',
            'end_time' => 'required_if:type,one-time|nullable|date|after:start_time',
            'startDate' => 'required_unless:type,one-time|nullable|date_format:Y-m-d',
            'endDate' => 'required_unless:type,one-time|nullable|date_format:Y-m-d|after_or_equal:startDate',
            'startTime' => 'required_if:type,recurring|nullable|date_format:H:i',
            'endTime' => 'required_if:type,recurring|nullable|date_format:H:i',
            'days' => 'required_if:type,recurring|nullable|string',
        ]);

        try {
            $intent = $authorizations->prepare($request->user(), ParkingSpot::findOrFail($data['spot_id']), $data);

            return response()->json(['clientSecret' => $intent->client_secret, 'status' => $intent->status]);
        } catch (ApiErrorException $e) {
            report($e);

            return response()->json(['message' => 'The card authorization could not be prepared. Please try again.'], 502);
        }
    }

    public function store(Request $request, BookingAuthorizations $authorizations)
    {
        $data = $request->validate(['checkout_id' => 'required|uuid']);
        $checkout = BookingCheckout::where('user_id', $request->user()->id)->findOrFail($data['checkout_id']);

        return $this->completeCheckout($checkout, $authorizations);
    }

    public function paymentReturn(Request $request, BookingCheckout $checkout, BookingAuthorizations $authorizations)
    {
        abort_unless($checkout->user_id === $request->user()->id, 404);

        return $this->completeCheckout($checkout, $authorizations);
    }

    private function completeCheckout(BookingCheckout $checkout, BookingAuthorizations $authorizations)
    {

        try {
            $checkout = $authorizations->sync($checkout);
        } catch (ApiErrorException $e) {
            report($e);
        }

        $booking = $checkout->bookings()->orderBy('start_time')->firstOrFail();

        return redirect()->route('bookings.show', $booking);
    }

    public function cancel(Request $request, Booking $booking, BookingAuthorizations $authorizations)
    {
        abort_unless($booking->user_id === $request->user()->id, 404);
        $checkout = $booking->checkout;
        abort_unless($checkout && $checkout->user_id === $request->user()->id, 404);

        try {
            $authorizations->cancelPending($checkout);
        } catch (ApiErrorException $e) {
            report($e);
            return back()->withErrors(['cancellation' => 'We could not release the card hold yet. Please try again or contact support.']);
        }

        return redirect()->route('bookings.show', $booking);
    }

    public function show(Booking $booking)
    {
        // Ensure user owns this booking
        if ($booking->user_id !== Auth::id()) {
            abort(403);
        }

        $booking->load(['spot.user', 'vehicle', 'spot.photos', 'checkout']);
        $confirmed = ($booking->checkout?->status ?? $booking->status) === BookingCheckout::CONFIRMED;

        $photos = $booking->spot->relationLoaded('photos') ? $booking->spot->getRelation('photos') : collect([]);
        $firstPhoto = $photos->first();
        $imageUrl = $firstPhoto ? asset('storage/' . $firstPhoto->image_path) : 'https://images.unsplash.com/photo-1506521781263-d8422e82f27a?q=80&w=1200';

        $formattedSpot = [
            'id' => $booking->spot->id,
            'title' => $confirmed ? $booking->spot->title : 'Parking reservation',
            'address' => $confirmed ? $booking->spot->address . ($booking->spot->city ? ', ' . $booking->spot->city : '') : $booking->spot->city,
            'city' => $booking->spot->city,
            'image' => $imageUrl,
            'latitude' => $confirmed ? $booking->spot->latitude : null,
            'longitude' => $confirmed ? $booking->spot->longitude : null,
            'owner' => $confirmed ? [
                'name' => $booking->spot->user->name,
                'email' => $booking->spot->user->email,
            ] : null,
        ];

        return Inertia::render('BookingDetails', [
            'booking' => [
                'id' => $booking->id,
                'start_time' => $booking->start_time,
                'end_time' => $booking->end_time,
                'last_parking_date' => $booking->checkout?->last_parking_date?->toDateString(),
                'subtotal' => $booking->subtotal,
                'service_fee' => $booking->service_fee,
                'tax' => $booking->tax,
                'gateway_fee' => $booking->gateway_fee,
                'total_price' => (float) $booking->total_price,
                'checkout_total' => $booking->checkout ? $booking->checkout->amount_cents / 100 : null,
                'paid_at' => $confirmed ? $booking->checkout?->paid_at?->toISOString() : null,
                'starts_on_confirmation' => ($booking->checkout?->starts_on_confirmation ?? false) && ! $confirmed,
                'mobile_number' => $booking->mobile_number,
                'status' => $booking->checkout?->status ?? $booking->status,
                'host_response_expires_at' => $booking->checkout?->expires_at?->toIso8601String(),
                'hold_expires_at' => ($booking->checkout?->hold_expires_at ?? $booking->checkout?->expires_at)?->toIso8601String(),
                'host_response_open' => $booking->checkout?->expires_at?->isFuture(),
                'release_reason' => $booking->checkout?->release_reason,
                'timezone' => $booking->timezone,
                'is_recurring' => $booking->is_recurring,
                'recurring_group_id' => $booking->recurring_group_id,
                'spaces_count' => (int) ($booking->spaces_count ?? 1),
                'created_at' => $booking->created_at,
            ],
            'spot' => $formattedSpot,
            'vehicle' => $booking->vehicle,
            'stripeKey' => config('services.stripe.key')
        ]);
    }
}
