<?php

namespace App\Http\Controllers;

use App\Models\ParkingRequest;
use App\Models\User;
use App\Services\BrevoService;
use App\Services\ParkingAccountSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ParkingRequestController extends Controller
{
    public function create(Request $request)
    {
        return Inertia::render('RequestParking', [
            'submissionId' => (string) Str::uuid(),
            'confirmation' => $request->session()->get('success'),
            'driverEmailSent' => $request->session()->get('parkingDriverEmailSent'),
        ]);
    }

    public function store(Request $request, BrevoService $brevo, ParkingAccountSetup $setup)
    {
        $data = $request->validate([
            'submission_id' => 'nullable|uuid',
            'location' => 'required|string|max:255',
            'parking_type' => 'required|in:hourly,daily,overnight,monthly',
            'vehicle_type' => 'required|string|max:100',
            'start_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
            'timezone' => 'required|timezone:all_with_bc',
            'budget' => 'nullable|numeric|min:0|max:100000',
            'name' => $request->user() ? 'exclude' : 'required|string|max:255',
            'email' => $request->user() ? 'exclude' : 'required|email|max:255',
            'phone' => 'required|string|max:30|regex:/^[+()0-9 .-]{7,30}$/',
        ]);

        $submissionId = $data['submission_id'] ?? (string) Str::uuid();
        unset($data['submission_id']);
        $driver = $request->user();
        $data['name'] = $driver?->name ?? $data['name'];
        $data['email'] = $driver?->email ?? Str::lower($data['email']);

        DB::transaction(function () use ($submissionId, $data, $driver) {
            if (ParkingRequest::whereKey($submissionId)->exists()) {
                return;
            }

            $account = $driver;
            if (! $account) {
                $account = User::whereRaw('LOWER(email) = ?', [$data['email']])->first()
                    ?? User::unguarded(fn () => User::firstOrCreate(['email' => $data['email']], fn () => [
                        'name' => $data['name'],
                        'password' => Hash::make(Str::random(48)),
                        'parking_setup_pending' => true,
                    ]));
            }

            ParkingRequest::firstOrCreate(['id' => $submissionId], [
                'user_id' => $driver || $account->parking_setup_pending ? $account->id : null,
                'details' => $data,
                'email_verified_at_submission' => $driver?->hasVerifiedEmail() ?? false,
            ]);
        });

        $parkingRequest = DB::transaction(function () use ($submissionId, $brevo, $setup) {
            $parkingRequest = ParkingRequest::whereKey($submissionId)->lockForUpdate()->firstOrFail();
            $details = $parkingRequest->details;

            if (! $parkingRequest->team_notified_at && $brevo->sendEmail(
                config('parking.requests_email'),
                'New parking request - Solo Park',
                view('emails.parking-request', compact('details', 'parkingRequest'))->render(),
            )) {
                $parkingRequest->team_notified_at = now();
            }

            if (! $parkingRequest->driver_notified_at) {
                $account = User::find($parkingRequest->user_id);
                $sent = $account?->parking_setup_pending
                    ? $setup->send($account)
                    : $brevo->sendEmail($details['email'], 'We received your SoloPark parking request',
                        view('emails.parking-request-confirmation')->render());

                if ($sent) {
                    $parkingRequest->driver_notified_at = now();
                }
            }

            $parkingRequest->save();

            return $parkingRequest;
        });

        if (! $parkingRequest->team_notified_at) {
            return back()->withErrors([
                'submission' => 'Your request was saved, but the team could not be notified. Please try again.',
            ])->withInput();
        }

        return back()->with([
            'success' => 'Your parking request has been sent. Our team will contact you if we find a suitable host.',
            'parkingDriverEmailSent' => (bool) $parkingRequest->driver_notified_at,
        ]);
    }
}
