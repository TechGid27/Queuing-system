<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\QueueEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_queue_cards_for_all_active_departments(): void
    {
        Department::create(['name' => 'Admission']);
        // 'Cashier' is seeded by the departments migration.

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Admission')
            ->assertSee('Cashier')
            ->assertSee('Now Serving')
            ->assertSee('Live Queue Status')
            ->assertSee('id="dashboard-summary"', false)
            ->assertSee('dept-'.Department::where('name', 'Admission')->first()->id.'-current')
            ->assertDontSee('id="department-chips"')
            ->assertDontSee('Staff Sign In');
    }

    public function test_dashboard_waiting_list_shows_at_most_five_tickets(): void
    {
        $cashier = Department::where('name', 'Cashier')->firstOrFail();

        foreach (range(1, 7) as $i) {
            QueueEntry::create([
                'ticket_number' => sprintf('W-%02d', $i),
                'name' => "Guest {$i}",
                'purpose' => 'Inquiry',
                'phone_number' => '091700000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'department_id' => $cashier->id,
                'queue_date' => today()->toDateString(),
                'status' => 'waiting',
            ]);
        }

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('W-05')
            ->assertDontSee('W-06')
            ->assertDontSee('W-07');
    }

    public function test_dashboard_hides_inactive_departments(): void
    {
        Department::create(['name' => 'Registrar', 'is_active' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Cashier')
            ->assertDontSee('Registrar');
    }

    public function test_queue_status_all_mode_returns_every_active_department(): void
    {
        $admission = Department::create(['name' => 'Admission']);
        $cashier = Department::where('name', 'Cashier')->firstOrFail();

        QueueEntry::create([
            'ticket_number' => 'A-001',
            'name' => 'Test Guest',
            'purpose' => 'Inquiry',
            'phone_number' => '09170000001',
            'department_id' => $admission->id,
            'queue_date' => today()->toDateString(),
            'status' => 'waiting',
        ]);

        $response = $this->getJson(route('api.queueStatus', ['all' => 1]));

        $response->assertOk()
            ->assertJsonStructure([
                'departments' => [
                    ['department_id', 'department_name', 'current', 'next', 'waiting_count'],
                ],
            ]);

        $ids = collect($response->json('departments'))->pluck('department_id')->all();
        $this->assertEqualsCanonicalizing([$admission->id, $cashier->id], $ids);

        $admissionPayload = collect($response->json('departments'))
            ->firstWhere('department_id', $admission->id);
        $this->assertSame(1, $admissionPayload['waiting_count']);
        $this->assertSame('Admission', $admissionPayload['department_name']);
    }

    public function test_single_department_status_mode_is_unchanged(): void
    {
        $cashier = Department::where('name', 'Cashier')->firstOrFail();

        $this->getJson(route('api.queueStatus', ['department_id' => $cashier->id]))
            ->assertOk()
            ->assertJsonPath('department_id', $cashier->id)
            ->assertJsonPath('department_name', 'Cashier');
    }
}
