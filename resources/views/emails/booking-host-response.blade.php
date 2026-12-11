<h1>Can you host this parking reservation?</h1>
<p>A driver has requested parking at {{ $checkout->spot?->title ?? 'your SoloPark listing' }}.</p>
<p><a href="{{ $link }}">Review the parking dates and respond</a></p>
<p>Please respond by {{ $checkout->expires_at->timezone($checkout->bookings()->first()?->timezone ?? 'America/Toronto')->format('M j, g:i a T') }}. If you confirm availability, SoloPark will charge the driver and email you both.</p>
