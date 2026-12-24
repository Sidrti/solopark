<?php

namespace App\Services;

use App\Models\ParkingSpot;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class BookingPrice
{
    public function __construct(private DailyBookingQuote $daily) {}

    public function quote(ParkingSpot $spot, array $data): array
    {
        $timezone = $data['timezone'];
        $spaces = $data['spaces_count'];
        $startsOnConfirmation = false;

        if ($data['type'] === 'recurring') {
            $price = $this->daily->quote($spot, $data);
            $periods = [];
            $days = explode(',', $data['days']);
            $last = CarbonImmutable::parse($data['endDate'], $timezone);

            for ($day = CarbonImmutable::parse($data['startDate'], $timezone); $day->lte($last); $day = $day->addDay()) {
                if (in_array($day->format('D'), $days, true)) {
                    $start = $day->setTimeFromTimeString($data['startTime']);
                    $end = $day->setTimeFromTimeString($data['endTime']);
                    $periods[] = [$start->utc(), ($end->lte($start) ? $end->addDay() : $end)->utc()];
                }
            }
        } else {
            if ($data['type'] === 'monthly') {
                $start = CarbonImmutable::parse($data['startDate'], $timezone)->startOfDay();
                $last = CarbonImmutable::parse($data['endDate'], $timezone)->startOfDay();
                $end = $last->addDay();
                $base = $spot->price_monthly * ceil($start->diffInDays($last) / 30);
                $rate = $spot->service_fee_monthly_percentage ?? 30;
                $startsOnConfirmation = $start->isToday();
            } else {
                $start = CarbonImmutable::parse($data['start_time']);
                $end = CarbonImmutable::parse($data['end_time']);
                $base = ($spot->price_hourly / 2) * ceil($start->diffInSeconds($end) / 1800);
                $rate = $spot->service_fee_percentage ?? 10;
            }

            $periods = [[$start->utc(), $end->utc()]];
            $subtotal = $base * $spaces;
            $fee = $subtotal * $rate / 100;
            $tax = ($subtotal + $fee) * 0.13;
            $gateway = ($subtotal + $fee + $tax) * 0.03;
            $price = [
                'subtotal' => $subtotal,
                'service_fee' => $fee,
                'tax' => $tax,
                'gateway_fee' => $gateway,
                'total_price' => ceil(round($subtotal + $fee + $tax + $gateway, 8)),
            ];
        }

        if ((! $startsOnConfirmation && $periods[0][0]->isPast()) || $periods[0][1]->lte($periods[0][0])) {
            throw ValidationException::withMessages(['start_time' => 'Choose a future parking start time and a valid end time.']);
        }

        return [$price, $periods, $startsOnConfirmation];
    }
}
