<?php

namespace App\Console\Commands;

use App\Services\Media\MediaLibrary;
use Illuminate\Console\Command;

class ImportWebsiteMedia extends Command
{
    protected $signature = 'media:import-existing';
    protected $description = 'Index existing public website images without moving files or reviving deleted media';

    public function handle(MediaLibrary $library): int
    {
        $result = $library->importExisting();
        $this->info("Imported: {$result['imported']}; already catalogued: {$result['existing']}; excluded/invalid: {$result['skipped']}.");
        return self::SUCCESS;
    }
}
