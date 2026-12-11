<?php

namespace Tests\Feature;

use App\Filament\Resources\ParkingSpots\Pages\EditParkingSpot;
use App\Filament\Resources\ParkingSpots\Pages\ListParkingSpots;
use App\Models\ParkingSpot;
use App\Models\ParkingSpotReviewStatus;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminParkingSpotReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_review_pending_spots_and_see_updated_counts(): void
    {
        $admin = User::factory()->create();
        config(['auth.admin_user_ids' => [(string) $admin->id]]);
        $this->actingAs($admin);

        $owner = User::factory()->create();
        $pending = $this->createSpot($owner, 'Pending driveway');
        $anotherPending = $this->createSpot($owner, 'Pending garage');
        $verified = $this->createSpot($owner, 'Verified driveway', approved: true);

        $this->get('/admin/parking-spots')->assertOk()->assertSee('Registered');

        $page = Livewire::test(ListParkingSpots::class)
            ->assertSet('activeTab', 'awaiting-action')
            ->assertCanSeeTableRecords([$pending, $anotherPending])
            ->assertCanNotSeeTableRecords([$verified]);

        $this->assertReviewCounts($page->html(), ['Registered' => 3, 'Verified' => 1, 'Rejected' => 0, 'Awaiting Action' => 2]);

        $page->callAction(TestAction::make('reject')->table($pending))
            ->assertCanNotSeeTableRecords([$pending])
            ->callAction(TestAction::make('approve')->table($anotherPending))
            ->assertCanNotSeeTableRecords([$anotherPending]);

        $this->assertSame(ParkingSpotReviewStatus::Rejected, $pending->fresh()->review_status);
        $this->assertFalse($pending->fresh()->is_active);
        $this->assertSame(ParkingSpotReviewStatus::Verified, $anotherPending->fresh()->review_status);
        $this->assertTrue($anotherPending->fresh()->is_active);
        $this->assertReviewCounts($page->html(), ['Registered' => 3, 'Verified' => 2, 'Rejected' => 1, 'Awaiting Action' => 0]);

        $page->set('activeTab', 'rejected')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$anotherPending, $verified])
            ->assertActionHidden(TestAction::make('approve')->table($pending))
            ->set('activeTab', 'verified')
            ->assertCanSeeTableRecords([$anotherPending, $verified])
            ->assertCanNotSeeTableRecords([$pending])
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$pending, $anotherPending, $verified]);

        Livewire::test(EditParkingSpot::class, ['record' => $pending->getRouteKey()])
            ->assertSchemaStateSet(['review_status' => ParkingSpotReviewStatus::Rejected])
            ->fillForm(['review_status' => 'awaiting-action'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(ParkingSpotReviewStatus::AwaitingAction, $pending->fresh()->review_status);
    }

    private function createSpot(User $owner, string $title, bool $approved = false): ParkingSpot
    {
        return ParkingSpot::create([
            'user_id' => $owner->id,
            'title' => $title,
            'address' => '10 Test Street',
            'city' => 'Toronto',
            'state' => 'Ontario',
            'country' => 'Canada',
            'latitude' => 43.65,
            'longitude' => -79.38,
            'contact_number' => '4165550123',
            'parking_type' => 'Driveway',
            'price_hourly' => 5,
            'is_approved' => $approved,
            'is_active' => $approved,
        ]);
    }

    private function assertReviewCounts(string $html, array $expected): void
    {
        foreach ($expected as $label => $count) {
            $this->assertMatchesRegularExpression(
                '/fi-wi-stats-overview-stat-label">\s*' . preg_quote($label, '/') . '\s*<\/span>\s*<\/div>\s*<div class="fi-wi-stats-overview-stat-value">\s*' . $count . '\s*<\/div>/',
                $html,
            );
        }
    }
}
