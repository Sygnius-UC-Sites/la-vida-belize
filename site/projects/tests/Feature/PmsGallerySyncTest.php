<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PmsRoomController;
use App\Models\Pms\HostawayData;
use App\Models\Pms\PmsRoom;
use App\Modules\VacationRental\Pms\Adapters\HostawayAdapter;
use App\Modules\VacationRental\Pms\PmsAdapter;
use App\Modules\VacationRental\Pms\PmsManager;
use App\Services\PmsGallerySyncService;
use App\Services\PmsPropertySyncService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Mockery;
use Tests\TestCase;

class PmsGallerySyncTest extends TestCase
{
    public function test_successful_sync_appends_all_photos_and_preserves_client_content_on_repeats(): void
    {
        $room = $this->room();
        DB::table('properties')->where('id', 1)->update([
            'pms_source' => 'hostaway', 'pms_room_id' => $room->id,
            'feature_image' => 'uploads/client-cover.jpg',
        ]);
        $original = [
            'property_id' => 1, 'image' => '//images.example.test/1.jpg',
            'caption' => 'Client caption', 'sorting' => 50, 'status' => 'false',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-02 00:00:00',
        ];
        $originalId = DB::table('property_galleries')->insertGetId($original);
        $uploadId = DB::table('property_galleries')->insertGetId([
            'property_id' => 1, 'image' => 'uploads/client-photo.jpg', 'caption' => 'Uploaded',
            'sorting' => 100, 'status' => 'true',
        ]);
        $upload = (array) DB::table('property_galleries')->find($uploadId);
        $data = $this->frontend(40);
        $this->sync($data);
        $this->sync($data);

        $this->assertSame(41, DB::table('property_galleries')->where('property_id', 1)->count());
        $saved = (array) DB::table('property_galleries')->find($originalId);
        foreach ($original as $key => $value) {
            $this->assertEquals($value, $saved[$key], $key);
        }
        $this->assertNotEmpty($saved['source_key']);
        $this->assertSame($upload, (array) DB::table('property_galleries')->find($uploadId));
        $this->assertSame('uploads/client-cover.jpg', DB::table('properties')->where('id', 1)->value('feature_image'));
        $this->assertSame(101, (int) DB::table('property_galleries')->where('image', 'https://images.example.test/2.jpg')->value('sorting'));
        $this->assertSame(40, DB::table('pms_images')->where('pms_source', 'hostaway')->count());

        // Stable provider IDs also prevent re-adding a photo after a client edits
        // its URL/caption/status and Hostaway rotates the source URL.
        DB::table('property_galleries')->where('id', $originalId)->update(['image' => 'uploads/replaced.jpg']);
        $data['images'][0] = 'https://images.example.test/rotated.jpg';
        $data['gallery_images'][0]['url'] = $data['images'][0];
        $this->sync($data);
        $this->assertSame(41, DB::table('property_galleries')->where('property_id', 1)->count());
        $this->assertDatabaseMissing('property_galleries', ['image' => $data['images'][0]]);
    }

    public function test_sync_preserves_other_providers_with_colliding_external_ids(): void
    {
        $this->room();
        DB::table('pms_images')->insert([
            'pms_source' => 'lodgify', 'pms_property_id' => 'listing-1', 'pms_room_id' => 'room-1',
            'url' => 'https://other.example.test/private.jpg',
        ]);
        $this->sync($this->frontend(25));
        $this->assertDatabaseHas('pms_images', [
            'pms_source' => 'lodgify', 'url' => 'https://other.example.test/private.jpg',
        ]);
        $this->assertSame(25, DB::table('pms_images')->where('pms_source', 'hostaway')->count());
    }

    public function test_only_explicit_provider_and_id_mappings_receive_backfill(): void
    {
        $room = $this->room();
        DB::table('properties')->where('id', 1)->update(['api_pms' => 'hostaway', 'api_id' => 'listing-1']);
        $linked = $this->property(['name' => 'Different name', 'seo_url' => 'different-slug']);
        // This optional integration table is installed on PMS-enabled hosts.
        Schema::create('pms_property_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cms_property_id');
            $table->string('provider_slug');
            $table->string('external_id');
        });
        DB::table('pms_property_links')->insert([
            'cms_property_id' => $linked, 'provider_slug' => 'hostaway', 'external_id' => 'room-1',
        ]);
        $unlinked = $this->property(['name' => $room->name, 'seo_url' => $room->seo_url]);
        $wrongProvider = $this->property(['api_pms' => 'lodgify', 'api_id' => 'listing-1']);
        $conflict = $this->property(['api_pms' => 'hostaway', 'api_id' => 'listing-1', 'pms_room_id' => 99999]);
        $this->sync($this->frontend(32));
        $this->assertSame(32, DB::table('property_galleries')->where('property_id', 1)->count());
        $this->assertSame(32, DB::table('property_galleries')->where('property_id', $linked)->count());
        foreach ([$unlinked, $wrongProvider, $conflict] as $id) {
            $this->assertSame(0, DB::table('property_galleries')->where('property_id', $id)->count());
        }
        Schema::drop('pms_property_links');
    }

    public function test_backfill_expands_a_legacy_twelve_photo_gallery_without_duplicates(): void
    {
        $images = $this->frontend(47)['images'];
        $room = $this->room(['images_json' => json_encode($images)]);
        DB::table('properties')->where('id', 1)->update(['pms_source' => 'hostaway', 'pms_room_id' => $room->id]);
        foreach (array_slice($images, 0, 12) as $i => $url) {
            DB::table('property_galleries')->insert([
                'property_id' => 1, 'image' => $url, 'caption' => 'Original ' . $i,
                'sorting' => $i + 1, 'status' => 'true',
            ]);
        }
        $service = app(PmsGallerySyncService::class);
        $this->assertSame(['properties' => 1, 'added' => 35], $service->syncLinkedProperties($room));
        $this->assertSame(['properties' => 1, 'added' => 0], $service->syncLinkedProperties($room));
        $this->assertSame(47, DB::table('property_galleries')->where('property_id', 1)->count());
        $this->assertSame('Original 0', DB::table('property_galleries')->where('image', $images[0])->value('caption'));
    }

    public function test_conflicting_legacy_room_and_explicit_links_fail_closed_for_both_source_rooms(): void
    {
        $roomA = $this->room(['images_json' => json_encode(['https://images.example.test/a.jpg'])]);
        $roomB = $this->room([
            'pms_property_id' => 'listing-2', 'pms_room_id' => 'room-2', 'seo_url' => 'room-b',
            'images_json' => json_encode(['https://images.example.test/b.jpg']),
        ]);
        Schema::create('pms_property_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cms_property_id');
            $table->string('provider_slug');
            $table->string('external_id');
        });
        try {
            // Legacy identity A conflicts with explicit link B.
            DB::table('properties')->where('id', 1)->update(['api_pms' => 'hostaway', 'api_id' => 'listing-1']);
            DB::table('pms_property_links')->insert([
                'cms_property_id' => 1, 'provider_slug' => 'hostaway', 'external_id' => 'room-2',
            ]);
            // Direct room A conflicts with a populated same-provider legacy B.
            $directConflict = $this->property([
                'pms_source' => 'hostaway', 'pms_room_id' => $roomA->id,
                'api_pms' => 'hostaway', 'api_id' => 'listing-2',
            ]);
            // Two explicit links also conflict when no other identity is set.
            $multipleLinks = $this->property([]);
            DB::table('pms_property_links')->insert([
                ['cms_property_id' => $multipleLinks, 'provider_slug' => 'hostaway', 'external_id' => 'room-1'],
                ['cms_property_id' => $multipleLinks, 'provider_slug' => 'hostaway', 'external_id' => 'room-2'],
            ]);
            $differentProvider = $this->property(['pms_source' => 'hostaway', 'pms_room_id' => $roomA->id]);
            DB::table('pms_property_links')->insert([
                'cms_property_id' => $differentProvider, 'provider_slug' => 'lodgify', 'external_id' => 'room-1',
            ]);
            // Consistent property/room aliases for the same listing remain valid.
            $consistent = $this->property([
                'pms_source' => 'hostaway', 'pms_room_id' => $roomA->id,
                'api_pms' => 'hostaway', 'api_id' => 'listing-1',
            ]);
            DB::table('pms_property_links')->insert([
                ['cms_property_id' => $consistent, 'provider_slug' => 'hostaway', 'external_id' => 'room-1'],
                ['cms_property_id' => $consistent, 'provider_slug' => 'hostaway', 'external_id' => 'listing-1'],
            ]);
            $service = app(PmsGallerySyncService::class);
            $this->assertSame([$consistent], $service->linkedPropertyIds($roomA));
            $this->assertSame([], $service->linkedPropertyIds($roomB));
            $service->syncLinkedProperties($roomA);
            $service->syncLinkedProperties($roomB);
            foreach ([1, $directConflict, $multipleLinks, $differentProvider] as $propertyId) {
                $this->assertSame(0, DB::table('property_galleries')->where('property_id', $propertyId)->count());
            }
            $this->assertSame(1, DB::table('property_galleries')->where('property_id', $consistent)->count());
        } finally {
            Schema::drop('pms_property_links');
        }
    }

    public function test_backfill_uses_provider_scoped_room_cache_is_dry_run_safe_and_idempotent(): void
    {
        $room = $this->room(['images_json' => json_encode($this->frontend(28)['images'])]);
        DB::table('properties')->where('id', 1)->update(['api_pms' => 'hostaway', 'api_id' => 'listing-1']);
        // Old pms_images rows have no provider. They must not leak another PMS's photos.
        DB::table('pms_images')->insert([
            'pms_room_id' => 'room-1', 'pms_property_id' => 'listing-1',
            'url' => 'https://other.example.test/unknown.jpg',
        ]);
        $this->artisan('pms:backfill-galleries', ['--provider' => 'hostaway', '--dry-run' => true])
            ->expectsOutputToContain('Would append 28 photo(s)')->assertSuccessful();
        $this->assertSame(0, DB::table('property_galleries')->count());
        $this->artisan('pms:backfill-galleries', ['--provider' => 'hostaway'])->assertSuccessful();
        $before = DB::table('property_galleries')->get()->toJson();
        $this->artisan('pms:backfill-galleries', ['--provider' => 'hostaway'])
            ->expectsOutputToContain('Appended 0 photo(s)')->assertSuccessful();
        $this->assertSame($before, DB::table('property_galleries')->get()->toJson());
        $this->assertDatabaseMissing('property_galleries', ['image' => 'https://other.example.test/unknown.jpg']);
    }

    public function test_multi_room_property_id_alone_is_not_an_authoritative_room_mapping(): void
    {
        $room = $this->room();
        $this->room(['pms_room_id' => 'room-2', 'seo_url' => 'other-room']);
        DB::table('properties')->where('id', 1)->update(['api_pms' => 'hostaway', 'api_id' => 'listing-1']);
        $this->assertSame([], app(PmsGallerySyncService::class)->linkedPropertyIds($room));
    }

    public function test_url_only_backfill_upgrades_provenance_when_a_fresh_sync_supplies_photo_ids(): void
    {
        $data = $this->frontend(20);
        $room = $this->room(['images_json' => json_encode($data['images'])]);
        DB::table('properties')->where('id', 1)->update(['pms_room_id' => $room->id, 'pms_source' => 'hostaway']);
        app(PmsGallerySyncService::class)->syncLinkedProperties($room);
        $this->sync($data);
        $data['images'][0] = 'https://images.example.test/rotated-after-backfill.jpg';
        $data['gallery_images'][0]['url'] = $data['images'][0];
        $this->sync($data);
        $this->assertSame(20, DB::table('property_galleries')->where('property_id', 1)->count());
        $this->assertDatabaseMissing('property_galleries', ['image' => $data['images'][0]]);
    }

    public function test_legacy_backfill_recovers_cached_hostaway_ids_before_first_fresh_sync_rotates_urls(): void
    {
        $data = $this->frontend(20);
        $room = $this->room(['images_json' => json_encode($data['images'])]);
        DB::table('properties')->where('id', 1)->update(['api_pms' => 'hostaway', 'api_id' => 'listing-1']);
        HostawayData::create([
            'pms_property_id' => 'listing-1',
            'raw_units_json' => json_encode(['id' => 'listing-1', 'listingImages' => $data['gallery_images']]),
        ]);
        app(PmsGallerySyncService::class)->syncLinkedProperties($room);
        $data['images'][0] = 'https://images.example.test/rotated-on-first-sync.jpg';
        $data['gallery_images'][0]['url'] = $data['images'][0];
        $this->sync($data);
        $this->assertSame(20, DB::table('property_galleries')->where('property_id', 1)->count());
        $this->assertDatabaseMissing('property_galleries', ['image' => $data['images'][0]]);
    }

    public function test_new_publish_and_republish_use_all_cached_source_images(): void
    {
        $room = $this->room(['images_json' => json_encode($this->frontend(35)['images'])]);
        Artisan::shouldReceive('call')->twice()->with('pms:sync-calendars', [
            '--provider' => 'hostaway', '--room' => 'room-1',
        ])->andReturn(0);
        $controller = new PmsRoomController(new PmsRoom());
        $request = Request::create('/admin/pms_rooms/' . $room->id . '/publish', 'POST');
        $controller->publishToSite($request, $room->id);
        $propertyId = DB::table('properties')->where('pms_room_id', $room->id)->value('id');
        $this->assertNotNull($propertyId);
        $this->assertSame(35, DB::table('property_galleries')->where('property_id', $propertyId)->count());
        $controller->publishToSite($request, $room->id);
        $this->assertSame(35, DB::table('property_galleries')->where('property_id', $propertyId)->count());
    }

    public function test_hostaway_requests_documented_complete_resources_and_retains_every_image(): void
    {
        $photos = [];
        for ($i = 125; $i >= 1; $i--) {
            $photos[] = ['id' => $i, 'url' => "https://images.example.test/{$i}.jpg", 'sortOrder' => $i, 'caption' => "Photo {$i}"];
        }
        $history = [];
        $adapter = $this->hostaway([
            new Response(200, [], json_encode(['status' => 'success', 'result' => [
                'id' => 123, 'name' => 'Full listing', 'listingImages' => $photos,
            ]])),
            new Response(200, [], json_encode(['status' => 'success', 'result' => []])),
        ], $history);
        $adapter->fetchAndSaveRawData('123');
        $this->assertSame('/v1/listings/123', $history[0]['request']->getUri()->getPath());
        $this->assertSame('includeResources=1', $history[0]['request']->getUri()->getQuery());
        $data = $adapter->getFrontendData('123');
        $this->assertCount(125, $data['images']);
        $this->assertSame('https://images.example.test/1.jpg', $data['images'][0]);
        $this->assertSame(125, $data['gallery_images'][124]['id']);
        $this->assertSame('Photo 125', $data['gallery_images'][124]['caption']);
        $this->assertCount(2, $history);
    }

    public function test_hostaway_rejects_missing_resources_or_wrong_listing_without_overwriting_cached_photos(): void
    {
        HostawayData::create(['pms_property_id' => '123', 'raw_units_json' => '{"existing":"cached"}']);
        foreach ([['id' => 123], ['id' => 999, 'listingImages' => []]] as $result) {
            $history = [];
            $adapter = $this->hostaway([new Response(200, [], json_encode(['status' => 'success', 'result' => $result]))], $history);
            try {
                $adapter->fetchAndSaveRawData('123');
                $this->fail('An incomplete/wrong listing must fail sync.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('complete listing resources', $exception->getMessage());
            }
            $this->assertSame('{"existing":"cached"}', HostawayData::where('pms_property_id', '123')->value('raw_units_json'));
        }
    }

    private function room(array $values = []): PmsRoom
    {
        return PmsRoom::create(array_merge([
            'pms_source' => 'hostaway', 'pms_property_id' => 'listing-1', 'pms_room_id' => 'room-1',
            'name' => 'Source listing', 'seo_url' => 'source-listing', 'status' => 'false', 'active' => 0,
        ], $values));
    }

    private function property(array $values): int
    {
        $row = (array) DB::table('properties')->find(1);
        unset($row['id']);
        return DB::table('properties')->insertGetId(array_merge($row, [
            'seo_url' => 'property-' . bin2hex(random_bytes(4)),
            'api_pms' => null, 'api_id' => null, 'pms_source' => null, 'pms_room_id' => null,
        ], $values));
    }

    private function frontend(int $count): array
    {
        $images = array_map(fn ($i) => "https://images.example.test/{$i}.jpg", range(1, $count));
        return [
            'title' => 'Updated Source Listing', 'room_type_id' => 'room-1', 'images' => $images,
            'gallery_images' => array_map(fn ($i) => ['id' => $i, 'url' => $images[$i - 1], 'caption' => "Source {$i}"], range(1, $count)),
        ];
    }

    private function sync(array $data): void
    {
        $adapter = Mockery::mock(PmsAdapter::class);
        $adapter->shouldReceive('fetchAndSaveRawData')->once()->with('listing-1');
        $adapter->shouldReceive('getFrontendData')->once()->with('listing-1')->andReturn($data);
        $manager = Mockery::mock(PmsManager::class);
        $manager->shouldReceive('driver')->once()->with('hostaway')->andReturn($adapter);
        $result = (new PmsPropertySyncService($manager))->sync('hostaway', 'listing-1');
        $this->assertTrue($result['success'], $result['message']);
    }

    private function hostaway(array $responses, array &$history): HostawayAdapter
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        return new HostawayAdapter(new Client(['base_uri' => 'https://api.hostaway.com/', 'handler' => $stack]));
    }
}
