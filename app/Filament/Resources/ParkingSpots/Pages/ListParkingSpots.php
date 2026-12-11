<?php

namespace App\Filament\Resources\ParkingSpots\Pages;

use App\Filament\Resources\ParkingSpots\ParkingSpotResource;
use App\Models\ParkingSpotReviewStatus;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class ListParkingSpots extends ListRecords
{
    protected static string $resource = ParkingSpotResource::class;

    protected ?array $reviewCounts = null;

    public function headerWidgets(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['md' => 2, 'xl' => 4])->schema([
                Stat::make('Registered', fn (): string => number_format(array_sum($this->getReviewCounts())))
                    ->icon('heroicon-o-map-pin')
                    ->url(ParkingSpotResource::getUrl('index', ['tab' => 'all'])),
                $this->reviewStat(ParkingSpotReviewStatus::Verified, 'heroicon-o-check-badge'),
                $this->reviewStat(ParkingSpotReviewStatus::Rejected, 'heroicon-o-x-circle'),
                $this->reviewStat(ParkingSpotReviewStatus::AwaitingAction, 'heroicon-o-clock')
                    ->description('Open the review queue')
                    ->descriptionColor('warning'),
            ]),
        ]);
    }

    public function getTabs(): array
    {
        $tabs = [];

        foreach (ParkingSpotReviewStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->getLabel())
                ->badge(fn (): int => $this->getReviewCounts()[$status->value])
                ->badgeColor($status->getColor())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withReviewStatus($status));
        }

        return $tabs + ['all' => Tab::make('All Spots')];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    private function reviewStat(ParkingSpotReviewStatus $status, string $icon): Stat
    {
        return Stat::make($status->getLabel(), fn (): string => number_format($this->getReviewCounts()[$status->value]))
            ->icon($icon)
            ->url(ParkingSpotResource::getUrl('index', ['tab' => $status->value]));
    }

    private function getReviewCounts(): array
    {
        if ($this->reviewCounts !== null) {
            return $this->reviewCounts;
        }

        $counts = array_fill_keys(array_column(ParkingSpotReviewStatus::cases(), 'value'), 0);
        $groups = ParkingSpotResource::getEloquentQuery()
            ->select('is_approved', 'is_rejected')
            ->selectRaw('COUNT(*) AS spot_count')
            ->groupBy('is_approved', 'is_rejected')
            ->get();

        foreach ($groups as $group) {
            $counts[$group->review_status->value] += (int) $group->spot_count;
        }

        return $this->reviewCounts = $counts;
    }
}
