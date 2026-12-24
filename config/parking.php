<?php

return [
    'requests_email' => env('PARKING_REQUESTS_EMAIL', 'contact@solopark.ca'),
    'host_response_minutes' => max(1, min(120, (int) env('PARKING_HOST_RESPONSE_MINUTES', 120))),
    // Manual payout estimates only; no automatic transfer is made.
    'host_deduction_percentage' => (float) env('HOST_PAYOUT_DEDUCTION_PERCENTAGE', 10),
];
