<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingCheckout extends Model
{
    public const AWAITING_PAYMENT = 'awaiting_payment';
    public const PENDING_HOST = 'pending_host';
    public const CAPTURE_PENDING = 'capture_pending';
    public const RELEASE_PENDING = 'release_pending';
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'hold_expires_at' => 'immutable_datetime',
            'host_resend_at' => 'immutable_datetime',
            'authorized_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'amount_cents' => 'integer',
            'session_count' => 'integer',
            'starts_on_confirmation' => 'boolean',
            'last_parking_date' => 'immutable_date',
            'sms_failed' => 'boolean',
            'host_emailed_at' => 'datetime',
            'driver_emailed_at' => 'datetime',
        ];
    }

    public function canResendHostRequest(): bool
    {
        return $this->status === self::PENDING_HOST
            && ! $this->expires_at->isFuture()
            && $this->hold_expires_at?->isFuture()
            && $this->payment_intent_id !== null;
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function spot(): BelongsTo
    {
        return $this->belongsTo(ParkingSpot::class, 'parking_spot_id');
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
