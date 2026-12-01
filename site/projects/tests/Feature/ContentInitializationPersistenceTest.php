<?php

namespace Tests\Feature;

use Database\Seeders\LaVidaAttractionsSeeder;
use Database\Seeders\LaVidaPropertiesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ContentInitializationPersistenceTest extends TestCase
{
    public function test_repeat_initialization_preserves_property_content_and_related_rows(): void
    {
        $public = public_path();
        $temporary = sys_get_temp_dir() . '/brad-seed-proof-' . bin2hex(random_bytes(8));
        File::makeDirectory($temporary, 0755, true);
        $this->app->usePublicPath($temporary);
        try {
            $this->seed(LaVidaPropertiesSeeder::class);
            $id = DB::table('properties')->where('seo_url', 'la-vida-belize-casa')->value('id');
            DB::table('properties')->where('id', $id)->update(['name' => 'Owner edited Casa', 'seo_url' => 'owner-renamed-casa', 'description' => 'Keep this description.']);
            // An upgraded site may already have renamed its starter before the
            // one-time initialization marker is first written.
            DB::table('basic_settings')->where('name', 'lavida_properties_initialized')->delete();
            foreach (['property_galleries', 'property_amenities', 'property_reviews'] as $table) {
                $first = DB::table($table)->where('property_id', $id)->value('id');
                if ($first) DB::table($table)->where('id', $first)->delete();
            }
            $before = [];
            foreach (['properties', 'property_galleries', 'property_amenities', 'property_amenity_groups', 'property_reviews'] as $table) {
                $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
            }
            $this->seed(LaVidaPropertiesSeeder::class);
            foreach ($before as $table => $rows) {
                $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table . ' must survive repeat initialization');
            }
            DB::table('properties')->where('id', $id)->delete();
            $this->seed(LaVidaPropertiesSeeder::class);
            $this->assertDatabaseMissing('properties', ['seo_url' => 'la-vida-belize-casa']);
            $this->assertDatabaseMissing('properties', ['seo_url' => 'owner-renamed-casa']);
            $this->seed(LaVidaAttractionsSeeder::class);
            $category = DB::table('attraction_categories')->orderBy('id')->first();
            DB::table('attraction_categories')->where('id', $category->id)->update(['name' => 'Owner category']);
            $this->seed(LaVidaAttractionsSeeder::class);
            $this->assertSame('Owner category', DB::table('attraction_categories')->where('id', $category->id)->value('name'));
        } finally {
            $this->app->usePublicPath($public);
            if (str_starts_with($temporary, sys_get_temp_dir() . '/brad-seed-proof-')) File::deleteDirectory($temporary);
        }
    }
}
