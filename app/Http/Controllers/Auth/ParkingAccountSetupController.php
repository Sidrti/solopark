<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ParkingAccountSetup;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ParkingAccountSetupController extends Controller
{
    public function create(Request $request, ?User $user = null)
    {
        $valid = $user && $this->canSetUp($request, $user);

        return Inertia::render('Auth/ParkingAccountSetup', [
            'setupUrl' => $valid ? $request->fullUrl() : null,
            'invalidLink' => $user && ! $valid,
            'status' => $request->session()->get('status'),
        ])->toResponse($request)->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, User $user)
    {
        if (! $this->canSetUp($request, $user)) {
            return $this->invalidLink();
        }

        $validator = Validator::make($request->all(), [
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['required', 'accepted'],
        ], [
            'terms.accepted' => 'You must accept the Terms of Service to register.',
        ]);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($request->fullUrl());
        }

        $updated = User::whereKey($user->id)
            ->where('parking_setup_pending', true)
            ->where('email', $user->email)
            ->update([
                'password' => Hash::make($validator->validated()['password']),
                'email_verified_at' => now(),
                'parking_setup_pending' => false,
            ]);

        if (! $updated) {
            return $this->invalidLink();
        }

        $user->refresh();
        event(new Verified($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    public function resend(Request $request, ParkingAccountSetup $setup)
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        $email = Str::lower($data['email']);

        RateLimiter::attempt('parking-account-setup:'.hash('sha256', $email), 1, function () use ($email, $setup) {
            $user = User::where('email', $email)->where('parking_setup_pending', true)->first();

            if ($user) {
                $setup->send($user);
            }
        }, 60);

        return redirect()->route('parking-account.link')
            ->with('status', 'If there’s a pending account for this email, we’ll send a new setup link.');
    }

    private function canSetUp(Request $request, User $user): bool
    {
        return $user->parking_setup_pending
            && $request->hasValidSignature()
            && $request->query('email_hash') === hash('sha256', $user->email);
    }

    private function invalidLink()
    {
        return redirect()->route('parking-account.link')
            ->with('status', 'This setup link is invalid, expired, or already used.');
    }
}
