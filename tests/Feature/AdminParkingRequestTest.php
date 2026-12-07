<?php

namespace Tests\Feature;

use App\Filament\Resources\ParkingRequests\Pages\ListParkingRequests;
use App\Models\ParkingRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminParkingRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_and_change_request_processing_status(): void
    {
        $admin = User::factory()->create();
        config(['auth.admin_user_ids' => [(string) $admin->id]]);
        $this->actingAs($admin);

        $unprocessed = $this->parkingRequest('North York');
        $processed = $this->parkingRequest('Scarborough');
        $processed->forceFill(['is_processed' => true])->save();

        $this->get('/admin/parking-requests')->assertOk()->assertSee('North York');
        $this->assertFalse($unprocessed->fresh()->is_processed);

        $table = Livewire::test(ListParkingRequests::class)
            ->assertCanSeeTableRecords([$processed, $unprocessed])
            ->filterTable('is_processed', false)
            ->assertCanSeeTableRecords([$unprocessed])
            ->assertCanNotSeeTableRecords([$processed])
            ->callTableAction('markProcessed', $unprocessed);

        $this->assertTrue($unprocessed->fresh()->is_processed);

        $table->filterTable('is_processed', true)
            ->assertCanSeeTableRecords([$processed, $unprocessed])
            ->callTableAction('markUnprocessed', $unprocessed)
            ->assertCanNotSeeTableRecords([$unprocessed]);

        $this->assertFalse($unprocessed->fresh()->is_processed);
    }

    public function test_driver_cannot_open_the_admin_request_list(): void
    {
        $this->get('/admin/parking-requests')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get('/admin/parking-requests')->assertForbidden();
    }

    private function parkingRequest(string $location): ParkingRequest
    {
        return ParkingRequest::create([
            'id' => (string) Str::uuid(),
            'details' => [
                'location' => $location,
                'parking_type' => 'daily',
                'start_date' => '2026-12-20',
                'start_time' => '16:30',
                'timezone' => 'America/Toronto',
                'name' => 'Test driver',
                'email' => 'driver@example.com',
                'phone' => '(416) 555-1234',
            ],
        ]);
    }
}
