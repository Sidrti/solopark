<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParkingRequest extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'user_id', 'details', 'email_verified_at_submission'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'email_verified_at_submission' => 'boolean',
            'is_processed' => 'boolean',
            'team_notified_at' => 'datetime',
            'driver_notified_at' => 'datetime',
        ];
    }
}
