<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\URL;

class ParkingAccountSetup
{
    public function __construct(private BrevoService $brevo) {}

    public function send(User $user): bool
    {
        $url = URL::temporarySignedRoute('parking-account.setup', now()->addHour(), [
            'user' => $user->getKey(),
            'email_hash' => hash('sha256', $user->email),
        ]);

        return $this->brevo->sendEmail(
            $user->email,
            'Finish setting up your SoloPark account',
            view('emails.parking-account-setup', ['url' => $url])->render(),
        );
    }
}
