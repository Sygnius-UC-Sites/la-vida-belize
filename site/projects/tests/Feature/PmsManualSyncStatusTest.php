<?php

namespace Tests\Feature;

use App\Console\Commands\SyncAllPmsData;
use App\Http\Controllers\Admin\PmsToolsController;
use App\Modules\VacationRental\Pms\PmsAdapter;
use App\Modules\VacationRental\Pms\PmsManager;
use App\Services\PmsPropertySyncService;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class PmsManualSyncStatusTest extends TestCase
{
    public function test_provider_listing_error_returns_failure_instead_of_success(): void
    {
        $adapter = Mockery::mock(PmsAdapter::class);
        $adapter->shouldReceive('listProperties')->once()->with([])->andReturn([
            'status' => 401, 'error' => 'Missing Hostaway credentials',
        ]);
        $this->manager($adapter);
        [$code, $output] = $this->runSync();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Missing Hostaway credentials', $output);
        $this->assertStringContainsString('1 failure(s)', $output);
        $this->assertStringNotContainsString('PMS Sync Complete!', $output);
    }

    public function test_adapter_loading_error_returns_failure(): void
    {
        $manager = Mockery::mock(PmsManager::class);
        $manager->shouldReceive('driver')->once()->with('hostaway')->andThrow(new \RuntimeException('Adapter unavailable'));
        $this->app->instance(PmsManager::class, $manager);
        [$code, $output] = $this->runSync();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Adapter unavailable', $output);
    }

    public function test_property_failure_returns_failure_and_still_processes_other_properties(): void
    {
        $adapter = $this->successfulListings([['id' => 123], ['id' => 456]]);
        $adapter->shouldReceive('listReservations')->once()->andReturn(['status' => 200, 'data' => ['result' => []]]);
        $this->manager($adapter);
        $sync = Mockery::mock(PmsPropertySyncService::class);
        $sync->shouldReceive('sync')->once()->with('hostaway', '123', Mockery::type('array'))
            ->andReturn(['success' => false, 'message' => 'Listing resources unavailable']);
        $sync->shouldReceive('sync')->once()->with('hostaway', '456', Mockery::type('array'))
            ->andReturn(['success' => true]);
        $this->app->instance(PmsPropertySyncService::class, $sync);
        [$code, $output] = $this->runSync();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Listing resources unavailable', $output);
        $this->assertStringContainsString('Synced property 456', $output);
    }

    public function test_booking_fetch_failure_returns_failure(): void
    {
        $adapter = $this->successfulListings([]);
        $adapter->shouldReceive('listReservations')->once()->andReturn(['status' => 503, 'error' => 'Provider temporarily unavailable']);
        $this->manager($adapter);
        [$code, $output] = $this->runSync();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Failed to fetch bookings', $output);
    }

    public function test_successful_empty_response_still_returns_success(): void
    {
        $adapter = $this->successfulListings([]);
        $adapter->shouldReceive('listReservations')->once()->andReturn(['status' => 200, 'data' => ['result' => []]]);
        $this->manager($adapter);
        [$code, $output] = $this->runSync();
        $this->assertSame(0, $code);
        $this->assertStringContainsString('PMS Sync Complete!', $output);
    }

    public function test_manual_sync_flashes_danger_for_command_failure(): void
    {
        Artisan::shouldReceive('call')->once()->with('pms:sync-all', ['--provider' => 'hostaway'])->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('Missing Hostaway credentials');
        (new PmsToolsController())->syncPmsData('hostaway');
        $this->assertStringContainsString('Missing Hostaway credentials', session('danger'));
        $this->assertNull(session('success'));
    }

    public function test_manual_sync_flashes_success_only_for_zero_exit_status(): void
    {
        Artisan::shouldReceive('call')->once()->with('pms:sync-all', ['--provider' => 'hostaway'])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('PMS Sync Complete!');
        (new PmsToolsController())->syncPmsData('hostaway');
        $this->assertStringContainsString('sync completed successfully', session('success'));
        $this->assertNull(session('danger'));
    }

    private function successfulListings(array $items): PmsAdapter
    {
        $adapter = Mockery::mock(PmsAdapter::class);
        $adapter->shouldReceive('listProperties')->once()->with([])->andReturn(['status' => 200, 'data' => ['result' => $items]]);
        return $adapter;
    }

    private function manager(PmsAdapter $adapter): void
    {
        $manager = Mockery::mock(PmsManager::class);
        $manager->shouldReceive('driver')->once()->with('hostaway')->andReturn($adapter);
        $this->app->instance(PmsManager::class, $manager);
    }

    private function runSync(): array
    {
        // Keep calendar/legacy side effects outside this focused exit-status test.
        $command = new class extends SyncAllPmsData {
            public function call($command, array $arguments = []) { return 0; }
        };
        $command->setLaravel($this->app);
        $output = new BufferedOutput();
        $code = $command->run(new ArrayInput(['--provider' => 'hostaway']), $output);
        return [$code, $output->fetch()];
    }
}
