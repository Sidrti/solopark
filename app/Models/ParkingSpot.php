<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingSpot extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'address',
        'city',
        'state',
        'country',
        'latitude',
        'longitude',
        'parking_type',
        'total_spaces',
        'price_hourly',
        'price_monthly',
        'price_daily',
        'price_monthly_limited',
        'is_24_7',
        'features',
        'additional_points',
        'is_active',
        'is_approved',
        'review_status',
        'contact_number',
        'dummy',
        'service_fee_percentage',
        'service_fee_monthly_percentage',
    ];

    protected $casts = [
        'total_spaces' => 'integer',
        'is_24_7' => 'boolean',
        'features' => 'array',
        'additional_points' => 'array',
        'price_hourly' => 'decimal:2',
        'price_monthly' => 'decimal:2',
        'price_daily' => 'decimal:2',
        'price_monthly_limited' => 'decimal:2',
        'is_active' => 'boolean',
        'is_approved' => 'boolean',
        'is_rejected' => 'boolean',
        'dummy' => 'boolean',
        'service_fee_percentage' => 'decimal:2',
        'service_fee_monthly_percentage' => 'decimal:2',
    ];

    protected function reviewStatus(): Attribute
    {
        return Attribute::make(
            get: fn () => match (true) {
                $this->is_approved => ParkingSpotReviewStatus::Verified,
                $this->is_rejected => ParkingSpotReviewStatus::Rejected,
                default => ParkingSpotReviewStatus::AwaitingAction,
            },
            set: fn (ParkingSpotReviewStatus|string $status) => (
                $status instanceof ParkingSpotReviewStatus ? $status : ParkingSpotReviewStatus::from($status)
            )->attributes(),
        );
    }

    public function scopeWithReviewStatus(Builder $query, ParkingSpotReviewStatus $status): Builder
    {
        return $query->where($status->attributes());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(ParkingSpotAvailability::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ParkingSpotPhoto::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
