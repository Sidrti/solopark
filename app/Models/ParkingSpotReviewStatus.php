<?php

namespace App\Models;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ParkingSpotReviewStatus: string implements HasColor, HasLabel
{
    case AwaitingAction = 'awaiting-action';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingAction => 'Awaiting Action',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingAction => 'warning',
            self::Verified => 'success',
            self::Rejected => 'danger',
        };
    }

    public function attributes(): array
    {
        return [
            'is_approved' => $this === self::Verified,
            'is_rejected' => $this === self::Rejected,
        ];
    }
}
