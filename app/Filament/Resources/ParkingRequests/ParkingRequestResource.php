<?php

namespace App\Filament\Resources\ParkingRequests;

use App\Filament\Resources\ParkingRequests\Pages\ListParkingRequests;
use App\Models\ParkingRequest;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ParkingRequestResource extends Resource
{
    protected static ?string $model = ParkingRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Submitted')->dateTime('M j, Y g:i a')->sortable(),
                TextColumn::make('details.location')->label('Location')->wrap(),
                TextColumn::make('details.vehicle_type')->label('Vehicle type')->placeholder('Not provided'),
                TextColumn::make('details.parking_type')->label('Parking type')->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('details.start_date')->label('Requested start')
                    ->formatStateUsing(fn (string $state, ParkingRequest $record) => $state.' '.$record->details['start_time'])
                    ->description(fn (ParkingRequest $record) => $record->details['timezone']),
                TextColumn::make('details.name')->label('Driver')
                    ->description(fn (ParkingRequest $record) => $record->details['email']),
                TextColumn::make('details.phone')->label('Phone'),
                TextColumn::make('details.budget')->label('Budget')->money('CAD')->placeholder('Not provided'),
                TextColumn::make('processing_status')->label('Status')->badge()
                    ->state(fn (ParkingRequest $record) => $record->is_processed ? 'Processed' : 'Unprocessed')
                    ->color(fn (ParkingRequest $record) => $record->is_processed ? 'success' : 'warning'),
            ])
            ->filters([
                TernaryFilter::make('is_processed')->label('Processing status')
                    ->placeholder('All requests')->trueLabel('Processed')->falseLabel('Unprocessed'),
            ])
            ->recordActions([
                Action::make('markProcessed')->label('Mark processed')
                    ->visible(fn (ParkingRequest $record) => ! $record->is_processed)
                    ->action(fn (ParkingRequest $record) => $record->forceFill(['is_processed' => true])->save()),
                Action::make('markUnprocessed')->label('Mark unprocessed')
                    ->visible(fn (ParkingRequest $record) => $record->is_processed)
                    ->action(fn (ParkingRequest $record) => $record->forceFill(['is_processed' => false])->save()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParkingRequests::route('/'),
        ];
    }
}
