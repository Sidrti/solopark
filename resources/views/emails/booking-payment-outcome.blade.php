@if ($confirmed)
    <h1>Your parking reservation is confirmed</h1>
    <p>The host confirmed availability. Your card was charged CA${{ number_format($checkout->amount_cents / 100, 2) }}.</p>
@else
    <h1>Your parking reservation was cancelled</h1>
    <p>We released the card authorization. Your card was not charged. Your bank may take some time to remove the pending hold.</p>
@endif
@if ($booking)
    <p><a href="{{ route('bookings.show', $booking) }}">View your reservation</a></p>
@endif
