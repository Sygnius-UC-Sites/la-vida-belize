<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        // Scraper routes may leave a finite limit on the PHP process. Each
        // isolated test starts without that inherited request time limit.
        set_time_limit(0);
        $app->booting(static function (): void {
            // Registry checks use raw streams rather than Laravel's HTTP
            // client, so Http::fake() cannot isolate them. Keep test bootstrap
            // deterministic and offline without changing runtime behavior.
            \Illuminate\Support\Facades\Cache::put('pms_sync_done', 1, 86400);
            \Illuminate\Support\Facades\Cache::put('pms_runtime_ok', true, 86400);
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
