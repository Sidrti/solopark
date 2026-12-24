<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\BrevoService;

class ContactController extends Controller
{
    public function submit(Request $request, BrevoService $brevo)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|min:10',
        ]);

        $html = view('emails.contact-us', ['contactData' => $validated])->render();
        if (! $brevo->sendEmail(
            config('parking.requests_email'),
            'New Contact Inquiry: ' . $validated['subject'],
            $html
        )) {
            return back()->withInput()->withErrors(['message' => 'Your message could not be sent. Please try again.']);
        }

        return back()->with('success', 'Message sent successfully!');
    }
}
