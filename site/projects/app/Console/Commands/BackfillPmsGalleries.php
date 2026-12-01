<?php

namespace App\Console\Commands;

use App\Models\Pms\PmsRoom;
use App\Services\PmsGallerySyncService;
use Illuminate\Console\Command;

class BackfillPmsGalleries extends Command
{
    protected $signature = 'pms:backfill-galleries
                            {--provider= : Restrict to one PMS provider}
                            {--room= : Restrict to one provider room ID}
                            {--dry-run : Report missing photos without writing anything}';

    protected $description = 'Append cached PMS photos to explicitly linked site galleries without replacing client content';

    public function handle(PmsGallerySyncService $galleries): int
    {
        $query = PmsRoom::query()->whereNotNull('pms_source')->whereNotNull('pms_room_id');
        if ($provider = $this->option('provider')) {
            $query->where('pms_source', strtolower((string) $provider));
        }
        if ($room = $this->option('room')) {
            $query->where('pms_room_id', (string) $room);
        }
        $rooms = $properties = $added = 0;
        $query->orderBy('id')->chunkById(100, function ($batch) use ($galleries, &$rooms, &$properties, &$added) {
            foreach ($batch as $room) {
                $result = $galleries->syncLinkedProperties($room, (bool) $this->option('dry-run'));
                $rooms++;
                $properties += $result['properties'];
                $added += $result['added'];
            }
        });
        $verb = $this->option('dry-run') ? 'Would append' : 'Appended';
        $this->info("{$verb} {$added} photo(s) across {$properties} linked gallery mapping(s); inspected {$rooms} cached PMS room(s). No remote requests made.");
        return self::SUCCESS;
    }
}
