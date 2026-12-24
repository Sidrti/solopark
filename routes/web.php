<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\BookingHostResponseController;
use App\Http\Controllers\BookingWebhooksController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home', [
    'canLogin' => Route::has('login'),
    'canRegister' => Route::has('register'),
    'laravelVersion' => Application::VERSION,
    'phpVersion' => PHP_VERSION,
    ]);
})->name('home');

Route::get('/search', [App\Http\Controllers\ParkingSpotController::class, 'index'])->name('search');

Route::get('/request-parking', [App\Http\Controllers\ParkingRequestController::class, 'create'])->name('parking-requests.create');
Route::post('/request-parking', [App\Http\Controllers\ParkingRequestController::class, 'store'])->middleware('throttle:5,1')->name('parking-requests.store');

Route::get('/contact-us', function () {
    return Inertia::render('ContactUs', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
})->name('contact-us');

Route::get('/terms-of-service', function () {
    return Inertia::render('TermsOfService', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
})->name('terms');

Route::get('/list-spot', function () {
    return Inertia::render('ListParkingSpot', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
})->middleware(['auth', 'verified'])->name('list-spot');

Route::post('/list-spot', [App\Http\Controllers\ParkingSpotController::class, 'store'])->middleware('auth');

Route::get('/spot/{id}', [App\Http\Controllers\ParkingSpotController::class, 'show'])->name('spot-details');

Route::get('/spot/{id}/book', [App\Http\Controllers\ParkingSpotController::class, 'book'])->middleware(['auth', 'verified'])->name('spot-book');

Route::get('/booking-response/{checkout}', [BookingHostResponseController::class, 'show'])
    ->middleware('throttle:30,1')->name('bookings.host-response');
Route::post('/booking-response/{checkout}', [BookingHostResponseController::class, 'store'])->middleware('throttle:15,1');
Route::post('/webhooks/stripe/bookings', [BookingWebhooksController::class, 'stripe']);
Route::post('/webhooks/brevo/booking-sms/{checkout}', [BookingWebhooksController::class, 'brevoSms'])
    ->middleware('signed')->name('webhooks.brevo-booking-sms');

// Dashboard route removed

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class , 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class , 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class , 'destroy'])->name('profile.destroy');
    Route::post('/vehicles', [App\Http\Controllers\VehicleController::class, 'store'])->name('vehicles.store');
    
    // Bookings
    Route::get('/my-bookings', [App\Http\Controllers\BookingController::class, 'history'])->name('bookings.history');
    Route::post('/bookings', [App\Http\Controllers\BookingController::class, 'store'])->name('bookings.store');
    Route::post('/bookings/payment-intent', [App\Http\Controllers\BookingController::class, 'createPaymentIntent'])
        ->middleware('throttle:10,1')->name('bookings.payment-intent');
    Route::get('/booking-payment-return/{checkout}', [App\Http\Controllers\BookingController::class, 'paymentReturn'])
        ->middleware('throttle:10,1')->name('bookings.payment-return');
    Route::post('/bookings/{booking}/cancel', [App\Http\Controllers\BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::get('/bookings/{booking}', [App\Http\Controllers\BookingController::class, 'show'])->name('bookings.show');

    // My Listings
    Route::get('/my-listings', [App\Http\Controllers\ParkingSpotController::class, 'userListings'])->name('spots.my-listings');
    Route::get('/spots/{spot}/edit', [App\Http\Controllers\ParkingSpotController::class, 'edit'])->name('spots.edit');
    Route::post('/spots/{spot}', [App\Http\Controllers\ParkingSpotController::class, 'update'])->name('spots.update'); // Using POST for multipart/form-data update
    Route::delete('/spots/{spot}', [App\Http\Controllers\ParkingSpotController::class, 'destroy'])->name('spots.destroy');
    Route::patch('/spots/{spot}/toggle-status', [App\Http\Controllers\ParkingSpotController::class, 'toggleStatus'])->name('spots.toggle-status');
    Route::get('/spots/{spot}/bookings', [App\Http\Controllers\ParkingSpotController::class, 'bookings'])->name('spots.bookings');
});

Route::post('/contact-us', [App\Http\Controllers\ContactController::class, 'submit'])->name('contact.submit');

require __DIR__ . '/auth.php';
