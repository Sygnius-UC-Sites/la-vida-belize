<?php

namespace Tests\Feature\Admin;

use App\Models\Cms;
use App\Models\User;
use App\Services\Media\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MediaSelectionIntegrationTest extends TestCase
{
    private string $mediaRoot;
    private string $originalPublic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPublic = public_path();
        $this->mediaRoot = sys_get_temp_dir() . '/brad-media-selection-' . bin2hex(random_bytes(8));
        File::makeDirectory($this->mediaRoot . '/uploads/media', 0755, true);
        $this->app->usePublicPath($this->mediaRoot);
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublic);
        if (str_starts_with($this->mediaRoot, sys_get_temp_dir() . '/brad-media-selection-')) {
            File::deleteDirectory($this->mediaRoot);
        }
        parent::tearDown();
    }

    private function image()
    {
        $file = UploadedFile::fake()->image('selection.png', 20, 20);
        copy($file->getRealPath(), $this->mediaRoot . '/uploads/media/selection.png');
        return app(MediaLibrary::class)->register('uploads/media/selection.png');
    }

    public function test_library_selection_saves_through_cms_and_settings_without_moving_shared_file(): void
    {
        $asset = $this->image();
        $page = Cms::create(['name' => 'Selection page', 'seo_url' => 'selection-page', 'templete' => 'common', 'publish' => 'published']);
        $this->put('/admin/cms/' . $page->id, [
            'name' => $page->name, 'seo_url' => $page->seo_url,
            '_media_selections' => json_encode(['image' => $asset->id]),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($asset->path, $page->fresh()->image);
        $this->post('/admin/setting', ['_media_selections' => json_encode(['header_logo' => $asset->id])])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($asset->path, DB::table('basic_settings')->where('name', 'header_logo')->value('value'));
        $this->put('/admin/cms/' . $page->id, ['name' => $page->name, 'seo_url' => $page->seo_url, 'remove_image' => 'yes'])
            ->assertSessionHasNoErrors();
        $this->assertFileExists($this->mediaRoot . '/' . $asset->path);
        $this->assertSame($asset->path, DB::table('basic_settings')->where('name', 'header_logo')->value('value'));
    }

    public function test_gallery_selection_attaches_reference_and_preserves_existing_gallery(): void
    {
        $asset = $this->image();
        $property = DB::table('properties')->where('id', 1)->first();
        $before = DB::table('property_galleries')->where('property_id', 1)->count();
        $this->put('/admin/properties/1', ['name' => $property->name, 'seo_url' => $property->seo_url, 'media_gallery_ids' => json_encode([$asset->id])])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('property_galleries', ['property_id' => 1, 'image' => $asset->path]);
        $this->assertSame($before + 1, DB::table('property_galleries')->where('property_id', 1)->count());
        $this->assertFileExists($this->mediaRoot . '/' . $asset->path);
    }

    public function test_quick_create_accepts_a_validated_library_image(): void
    {
        $asset = $this->image();
        $this->postJson('/admin/locations/quick-create', ['name' => 'Image Location', 'seo_url' => 'image-location', '_media_selections' => json_encode(['image' => $asset->id])])
            ->assertSuccessful();
        $this->assertDatabaseHas('locations', ['seo_url' => 'image-location', 'image' => $asset->path]);
    }

    public function test_partial_image_save_preserves_overrides_and_other_property_galleries(): void
    {
        $asset = $this->image();
        $property = DB::table('properties')->where('id', 1)->first();
        DB::table('properties')->where('id', 1)->update([
            'rental_agreement_template_html' => '<p>Custom agreement</p>',
            'rental_agreement_house_rules_html' => '<p>Custom rules</p>',
        ]);
        $otherId = DB::table('properties')->insertGetId([
            'name' => 'Other gallery', 'seo_url' => 'other-gallery', 'instant_booking_button' => '',
        ]);
        $own = DB::table('property_galleries')->insertGetId(['property_id' => 1, 'image' => 'uploads/own.png']);
        $other = DB::table('property_galleries')->insertGetId(['property_id' => $otherId, 'image' => 'uploads/other.png']);
        $this->put('/admin/properties/1', [
            'name' => $property->name, 'seo_url' => $property->seo_url,
            'preloaded' => [$own], '_media_selections' => json_encode(['feature_image' => $asset->id]),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('property_galleries', ['id' => $other, 'property_id' => $otherId]);
        $this->assertDatabaseHas('properties', [
            'id' => 1, 'feature_image' => $asset->path,
            'rental_agreement_template_html' => '<p>Custom agreement</p>',
            'rental_agreement_house_rules_html' => '<p>Custom rules</p>',
        ]);
        $this->put('/admin/properties/1', [
            'name' => $property->name, 'seo_url' => $property->seo_url, '_property_editor' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull(DB::table('properties')->where('id', 1)->value('rental_agreement_template_html'));
        $this->assertNull(DB::table('properties')->where('id', 1)->value('rental_agreement_house_rules_html'));
    }

    public function test_stale_or_non_image_selections_are_rejected(): void
    {
        $this->postJson('/admin/setting', ['_media_selections' => json_encode(['header_logo' => 999999])])->assertUnprocessable();
        $asset = $this->image();
        $this->postJson('/admin/setting', ['_media_selections' => json_encode(['website' => $asset->id])])->assertUnprocessable();
    }
}
