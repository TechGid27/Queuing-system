<?php

namespace Tests\Feature;

use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TvDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_tv_display_shows_all_departments_without_selector(): void
    {
        Department::create(['name' => 'Admission']);

        $this->get(route('tv'))
            ->assertOk()
            ->assertSee('Admission')
            ->assertSee('Cashier')
            ->assertSee('All Departments')
            ->assertDontSee('id="tv-department"');
    }

    public function test_tv_display_renders_department_cards_and_ticker(): void
    {
        $cashier = Department::where('name', 'Cashier')->firstOrFail();

        $this->get(route('tv'))
            ->assertOk()
            ->assertSee('Now Serving')
            ->assertSee('Up Next')
            ->assertSee('ticker-inner', false)
            ->assertSee('data-dept="'.$cashier->id.'"', false)
            ->assertSee('tv-dept-'.$cashier->id.'-pause', false);
    }

    public function test_tv_display_shows_lunch_banner_with_resume_time(): void
    {
        Department::where('name', 'Cashier')->firstOrFail()->update([
            'queue_paused' => true,
            'lunch_break_paused' => true,
        ]);

        $this->get(route('tv'))
            ->assertOk()
            ->assertSee('LUNCH BREAK — queues resume at 13:30');
    }

    public function test_tv_display_manual_pause_does_not_show_lunch_banner(): void
    {
        Department::where('name', 'Cashier')->firstOrFail()->update([
            'queue_paused' => true,
            'lunch_break_paused' => false,
        ]);

        $this->get(route('tv'))
            ->assertOk()
            ->assertSee('QUEUE ON BREAK')
            ->assertDontSee('LUNCH BREAK — queues resume at 13:30');
    }

    public function test_status_payload_exposes_lunch_end(): void
    {
        DB::table('settings')->where('key', 'lunch_break_end')->update(['value' => '13:00']);

        $this->getJson(route('api.queueStatus', [
            'department_id' => Department::where('name', 'Cashier')->first()->id,
        ]))
            ->assertOk()
            ->assertJsonPath('lunch_end', '13:00');
    }
}
