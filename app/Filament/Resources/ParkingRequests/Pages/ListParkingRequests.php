<?php

namespace App\Filament\Resources\ParkingRequests\Pages;

use App\Filament\Resources\ParkingRequests\ParkingRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListParkingRequests extends ListRecords
{
    protected static string $resource = ParkingRequestResource::class;
}
