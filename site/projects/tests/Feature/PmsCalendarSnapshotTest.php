<?php
namespace Tests\Feature;

use App\Http\Controllers\AvailabilityController;
use App\Models\Pms\PmsRoom;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PmsCalendarSnapshotTest extends TestCase
{
    private function room(): PmsRoom
    {
        return PmsRoom::create(['pms_source' => 'hostaway', 'pms_property_id' => '212730',
            'pms_room_id' => '212730', 'name' => 'Calendar fixture', 'seo_url' => 'calendar-fixture',
            'status' => 'true', 'currency' => 'USD']);
    }

    public function test_snapshot_preserves_rates_restrictions_and_turnover_and_closes_unknown_coverage(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        $room = $this->room();
        foreach ([['2026-12-01', 0, 231, 2], ['2026-12-02', 0, 223, 2],
            ['2026-12-03', 1, 217, 1], ['2026-12-04', 1, 226, 2]] as [$date, $state, $rate, $min]) {
            DB::table('pms_calendar')->insert(['pms_source' => 'hostaway', 'pms_property_id' => '212730',
                'pms_room_id' => '212730', 'date' => $date, 'state' => $state,
                'nightly_rate' => $rate, 'min_stay' => $min, 'currency' => 'USD', 'synced_at' => now()]);
        }
        // An unrelated provider with the same external room identifier cannot override Hostaway.
        DB::table('pms_calendar')->insert(['pms_source' => 'guesty', 'pms_property_id' => '212730',
            'pms_room_id' => '212730', 'date' => '2026-12-03', 'state' => 0, 'nightly_rate' => 999, 'synced_at' => now()]);
        $snapshot = app(AvailabilityController::class)->snapshot($room);
        $this->assertContains('2026-12-01', $snapshot['no_checkin']);
        $this->assertNotContains('2026-12-01', $snapshot['blocked']); // checkout morning remains valid
        $this->assertContains('2026-12-02', $snapshot['blocked']);
        $this->assertNotContains('2026-12-03', $snapshot['blocked']);
        $this->assertContains('2026-12-03', $snapshot['no_checkout']);
        $this->assertSame(217.0, ((array) $snapshot['rates'])['2026-12-03']);
        $this->assertSame(2, ((array) $snapshot['min_stay_by_date'])['2026-12-04']);
        $this->assertSame(1, $snapshot['min_stay']);
        $this->assertContains('2026-12-05', $snapshot['blocked']); // first unknown day must not reopen as turnover
        $this->assertContains($snapshot['end_date'], $snapshot['blocked']);
    }

    public function test_empty_calendar_is_closed_in_initial_html_snapshot(): void
    {
        $snapshot = app(AvailabilityController::class)->snapshot($this->room());
        $this->assertContains(now()->toDateString(), $snapshot['blocked']);
        $this->assertEmpty((array) $snapshot['rates']);
    }

    public function test_arrival_departure_and_maximum_stays_do_not_block_valid_spanning_stays(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        $room = $this->room();
        foreach (range(1, 4) as $day) {
            DB::table('pms_calendar')->insert(['pms_source' => 'hostaway', 'pms_property_id' => '212730',
                'pms_room_id' => '212730', 'date' => '2026-12-0' . $day, 'state' => 1,
                'max_stay' => $day === 1 ? 7 : 2, 'closed_to_arrival' => $day === 2,
                'closed_to_departure' => $day === 2, 'synced_at' => now()]);
        }
        $snapshot = app(AvailabilityController::class)->snapshot($room);
        $this->assertNotContains('2026-12-02', $snapshot['blocked']);
        $this->assertNotContains('2026-12-02', $snapshot['occupied_nights']);
        $this->assertContains('2026-12-02', $snapshot['no_checkin']);
        $this->assertContains('2026-12-02', $snapshot['no_checkout']);
        $this->assertSame(7, ((array) $snapshot['max_stay_by_date'])['2026-12-01']);
        $this->assertNull($snapshot['max_stay']);
    }

    public function test_legacy_public_link_receives_canonical_snapshot_and_pms_widget(): void
    {
        $room = $this->room();
        DB::table('properties')->where('id', 1)->update(['pms_source' => null, 'pms_room_id' => null,
            'api_pms' => 'hostaway', 'api_id' => '212730', 'seo_url' => 'legacy-calendar-link']);
        $response = $this->get('/stay/legacy-calendar-link');
        $response->assertOk();
        $response->assertSee('window.PMS_WIDGET', false);
        $response->assertSee('data-availability=', false);
        $response->assertSee('"roomId":' . $room->id, false);
        $html = $response->getContent();
        preg_match("/data-availability='([^']+)'/", $html, $matches);
        $availability = json_decode(html_entity_decode($matches[1]), true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains(now()->toDateString(), $availability['blocked']);
        $this->assertEmpty($availability['rates']);
    }

    public function test_live_hostaway_response_does_not_open_missing_dates_or_unknown_status(): void
    {
        $result = app(AvailabilityController::class)->normalizePublic(['status' => 200, 'data' => ['result' => [
            ['date' => '2026-12-01', 'isAvailable' => 1, 'price' => 217],
            ['date' => '2026-12-02', 'price' => 222],
        ]]], 'hostaway', '2026-12-01', '2026-12-03');
        $this->assertNotContains('2026-12-01', $result['blocked']);
        $this->assertContains('2026-12-02', $result['hard_blocked']);
        $this->assertContains('2026-12-03', $result['hard_blocked']);
    }

    public function test_sync_reports_provider_failure(): void
    {
        $this->room();
        $adapter = \Mockery::mock(\App\Modules\VacationRental\Pms\PmsAdapter::class);
        $adapter->shouldReceive('getAvailability')->once()->andReturn(['status' => 503]);
        $manager = \Mockery::mock(\App\Modules\VacationRental\Pms\PmsManager::class);
        $manager->shouldReceive('driver')->with('hostaway')->andReturn($adapter);
        $this->app->instance(\App\Modules\VacationRental\Pms\PmsManager::class, $manager);
        $this->artisan('pms:sync-calendars', ['--provider' => 'hostaway'])->assertExitCode(1);
    }
}
