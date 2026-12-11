<?php

namespace App\Filament\Resources\ParkingSpots\Tables;

use App\Filament\Resources\ParkingSpots\ParkingSpotResource;
use App\Models\ParkingSpot;
use App\Models\ParkingSpotReviewStatus;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ParkingSpotsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('review_status')
                    ->label('Review Status')
                    ->badge(),
                TextColumn::make('user.name')
                    ->label('Owner')
                    ->description(fn ($record) => $record->user?->email)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('address')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('city')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('contact_number')
                    ->label('Contact')
                    ->searchable(),

                TextColumn::make('parking_type')
                    ->label('Type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('total_spaces')
                    ->label('Spaces')
                    ->sortable(),
                TextColumn::make('price_hourly')
                    ->label('Hourly')
                    ->formatStateUsing(fn ($state) => $state ? 'CA$ ' . number_format($state, 2) : '—')
                    ->sortable(),
                TextColumn::make('price_daily')
                    ->label('Daily (12h)')
                    ->formatStateUsing(fn ($state) => $state ? 'CA$ ' . number_format($state, 2) : '—')
                    ->sortable(),
                TextColumn::make('price_monthly_limited')
                    ->label('Monthly (Ltd)')
                    ->formatStateUsing(fn ($state) => $state ? 'CA$ ' . number_format($state, 2) : '—')
                    ->sortable(),
                TextColumn::make('price_monthly')
                    ->label('Monthly')
                    ->formatStateUsing(fn ($state) => $state ? 'CA$ ' . number_format($state, 2) : '—')
                    ->sortable(),
                TextColumn::make('service_fee_percentage')
                    ->label('Fee (H/M)')
                    ->formatStateUsing(fn ($state, $record) => ($state ? number_format($state, 0) . '%' : '10%') . ' / ' . ($record->service_fee_monthly_percentage ? number_format($record->service_fee_monthly_percentage, 0) . '%' : '30%'))
                    ->sortable(),
                IconColumn::make('is_24_7')
                    ->boolean()
                    ->label('24/7')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->boolean()
                    ->label('Active')
                    ->sortable(),
                IconColumn::make('dummy')
                    ->boolean()
                    ->label('Booked')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload()
                    ->label('Owner'),
                SelectFilter::make('parking_type')
                    ->options([
                        'Driveway' => 'Driveway',
                        'Garage' => 'Garage',
                        'Uncovered Lot' => 'Uncovered Lot',
                        'Covered Lot' => 'Covered Lot',
                        'Backyard' => 'Backyard',
                    ]),
                TernaryFilter::make('is_active')
                    ->label('Active Status'),
                TernaryFilter::make('is_24_7')
                    ->label('24/7 Availability'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->authorize(fn (ParkingSpot $record): bool => ParkingSpotResource::canEdit($record))
                    ->visible(fn (ParkingSpot $record): bool => $record->review_status === ParkingSpotReviewStatus::AwaitingAction)
                    ->requiresConfirmation()
                    ->modalHeading('Approve Parking Spot')
                    ->modalDescription('This verifies the spot and activates it for bookings.')
                    ->successNotificationTitle('Parking spot approved and activated')
                    ->action(fn (Action $action, ParkingSpot $record) => self::review($action, $record, ParkingSpotReviewStatus::Verified)),
                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->authorize(fn (ParkingSpot $record): bool => ParkingSpotResource::canEdit($record))
                    ->visible(fn (ParkingSpot $record): bool => $record->review_status === ParkingSpotReviewStatus::AwaitingAction)
                    ->requiresConfirmation()
                    ->modalHeading('Reject Parking Spot')
                    ->modalDescription('This records the rejection and takes the spot out of the review queue.')
                    ->successNotificationTitle('Parking spot rejected')
                    ->action(fn (Action $action, ParkingSpot $record) => self::review($action, $record, ParkingSpotReviewStatus::Rejected)),
                EditAction::make(),
                DeleteAction::make(),
            ], position: RecordActionsPosition::BeforeCells)
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function review(Action $action, ParkingSpot $record, ParkingSpotReviewStatus $status): void
    {
        $updated = ParkingSpot::query()
            ->whereKey($record->getKey())
            ->withReviewStatus(ParkingSpotReviewStatus::AwaitingAction)
            ->update($status->attributes() + ['is_active' => $status === ParkingSpotReviewStatus::Verified]);

        if ($updated) {
            $action->success();
        } else {
            $action->failureNotificationTitle('This parking spot has already been reviewed')->failure();
        }
    }
}
