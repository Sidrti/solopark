<?php

namespace App\Filament\Resources\Bookings\Tables;

use App\Filament\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\BookingCheckout;
use App\Services\BookingAuthorizations;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Stripe\Exception\ApiErrorException;

class BookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('checkout'))
            ->columns([
                TextColumn::make('id')
                    ->formatStateUsing(fn ($state) => $state)
                    ->sortable(),
                TextColumn::make('user.name')->searchable()->sortable(),
                TextColumn::make('mobile_number')
                    ->label('Phone Number')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('spot.title')->searchable()->sortable(),
                TextColumn::make('total_price')
                    ->formatStateUsing(fn ($state) => 'CA$ '.number_format($state, 2))
                    ->sortable(),
                TextColumn::make('manual_payout_estimate')
                    ->label('Host payout estimate')
                    ->state(fn ($record) => $record->status === 'confirmed'
                        ? (float) $record->subtotal * (1 - config('parking.host_deduction_percentage') / 100) : null)
                    ->formatStateUsing(fn ($state) => 'CA$ ' . number_format($state, 2))
                    ->tooltip('Manual payout estimate after host deduction; no automatic payout.'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Booking $record): string => $record->checkout?->canResendHostRequest()
                        ? 'Host response overdue'
                        : str($state)->replace('_', ' ')->headline()->toString())
                    ->color(fn (string $state): string => match ($state) {
                        'confirmed' => 'success',
                        'pending', 'pending_host', 'awaiting_payment' => 'warning',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('checkout.hold_expires_at')
                    ->label('Card hold cutoff')
                    ->state(fn (Booking $record) => $record->checkout?->status === BookingCheckout::PENDING_HOST
                        ? $record->checkout->hold_expires_at : null)
                    ->dateTime('M d, Y g:i a T', fn (Booking $record) => $record->timezone ?? 'America/Toronto'),
                TextColumn::make('created_at')
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('host_response_overdue')
                    ->label('Host response overdue')
                    ->query(fn (Builder $query) => $query->whereHas('checkout', fn (Builder $checkout) => $checkout
                        ->where('status', BookingCheckout::PENDING_HOST)
                        ->where('expires_at', '<=', now())
                        ->where('hold_expires_at', '>', now())
                        ->whereNotNull('payment_intent_id'))),
            ])
            ->recordActions([
                Action::make('resendHostRequest')
                    ->label('Resend host link')
                    ->icon('heroicon-o-paper-airplane')
                    ->authorize(fn (Booking $record): bool => BookingResource::canEdit($record))
                    ->visible(fn (Booking $record): bool => $record->checkout?->canResendHostRequest() ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('Send a fresh approval link by SMS and email. Host approval will charge the driver if the card hold is still valid.')
                    ->action(fn (Booking $record) => self::resendHostRequest($record)),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function resendHostRequest(Booking $booking): void
    {
        try {
            $checkout = $booking->checkout
                ? app(BookingAuthorizations::class)->resendHostRequest($booking->checkout)
                : null;
        } catch (ApiErrorException $e) {
            report($e);
            Notification::make()->title('Could not verify the card hold. Try again.')->danger()->send();

            return;
        }

        if (! $checkout) {
            Notification::make()->title('This request is no longer eligible for a resend')->warning()->send();
        } elseif ($checkout->sms_message_id && $checkout->host_emailed_at) {
            Notification::make()->title('Host link resent by SMS and email')->success()->send();
        } else {
            Notification::make()->title('Request reopened. One or more delivery attempts failed.')->warning()->send();
        }
    }
}
