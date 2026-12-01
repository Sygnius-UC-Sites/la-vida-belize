<?php

namespace Tests\Feature\Admin;

use App\Helper\FeatureFlags;
use App\Models\Cms;
use App\Services\Media\MediaPlacementIndex;
use App\Services\Media\MediaUsageResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class MediaPlacementIndexTest extends MediaLibraryTest
{
    public function test_effective_cms_defaults_and_overrides_are_indexed_with_friendly_editor_links(): void
    {
        $default = $this->image('assets/hero-poster.webp');
        $override = $this->image('assets/my-new-hero.png');
        Cms::where('templete', 'home')->delete();
        $page = Cms::create(['name' => 'Our homepage', 'seo_url' => 'media-home', 'templete' => 'home', 'publish' => 'published']);
        $this->signIn();
        $this->getJson('/_test/media?category=home')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $default->id)->assertJsonPath('data.0.placements.0.owner_label', 'Our homepage')
            ->assertJsonPath('data.0.placements.0.edit_url', url('admin/cms/'.$page->id.'/edit').'?media_field=content-content_002');
        $page->update(['brad_content' => ['content_002' => 'https://old.example/site/assets/my-new-hero.png?v=4']]);
        $this->getJson('/_test/media?category=home')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $override->id);
        $this->getJson('/_test/media?category=unused')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $default->id);
    }

    public function test_legacy_alias_then_explicit_empty_override_match_site_content_resolution(): void
    {
        $photo = $this->image();
        $page = Cms::create(['name' => 'About', 'seo_url' => 'media-about', 'templete' => 'about', 'publish' => 'published', 'inner_banner_image' => $photo->path]);
        $this->assertNotEmpty(app(MediaPlacementIndex::class)->placements($photo));
        $fields = app(\App\Services\SiteContent::class)->fields($page);
        $key = array_key_first(array_filter($fields, fn ($f) => ($f['alias'] ?? '') === 'inner_banner_image'));
        $page->update(['brad_content' => [$key => '']]);
        $this->assertSame([], app(MediaPlacementIndex::class)->placements($photo));
    }

    public function test_shared_photo_has_multiple_dynamic_property_areas_and_unique_facets(): void
    {
        $photo = $this->image();
        DB::table('properties')->where('id', 1)->update(['name' => 'Renamed Casa', 'feature_image' => $photo->path]);
        $second = (array) DB::table('properties')->where('id', 1)->first();
        $second['id'] = 512;
        $second['name'] = 'Garden Studio';
        $second['seo_url'] = 'media-studio';
        DB::table('properties')->insert($second);
        DB::table('property_galleries')->insert(['property_id' => 512, 'image' => '/assets//photo.png?v=2', 'status' => 'true']);
        $this->signIn();
        $response = $this->getJson('/_test/media?category=current')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame(['property-1', 'property-512'], array_column($response->json('data.0.categories'), 'id'));
        $facets = array_column($response->json('categories'), null, 'id');
        $this->assertSame(1, $facets['current']['count']);
        $this->assertSame('Renamed Casa', $facets['property-1']['label']);
        $this->assertSame(1, $facets['property-512']['count']);
        $this->getJson('/_test/media?search=Garden%20Studio&category=property-512')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame(1, \App\Models\MediaAsset::count());
    }

    public function test_legacy_amenity_group_association_and_section_authorization(): void
    {
        $photo = $this->image();
        $group = DB::table('property_amenity_groups')->insertGetId(['property_id' => 1, 'name' => 'Outdoor']);
        $amenity = DB::table('property_amenities')->insertGetId(['property_amenity_id' => $group, 'name' => 'Pool', 'image' => $photo->path]);
        $placement = app(MediaPlacementIndex::class)->placements($photo)[0];
        $this->assertSame('property-1', $placement['category_id']);
        $this->assertStringContainsString('/group-amenities/'.$group.'/amenities/'.$amenity.'/edit?media_field=image', $placement['edit_url']);
        DB::table('property_spaces')->insert(['property_id' => 1, 'space_name' => 'Old patio', 'space_image' => $photo->path]);
        $space = collect(app(MediaPlacementIndex::class)->placements($photo))->firstWhere('field_label', 'Space — Old patio');
        $this->assertNull($space['edit_url']);
        $this->assertStringContainsString('legacy space', $space['note']);
        FeatureFlags::save(['prop_section_amenities' => false]);
        $this->assertNull(app(MediaPlacementIndex::class)->placements($photo)[0]['edit_url']);
        FeatureFlags::save([]);
    }

    public function test_configured_inherited_stock_and_native_branding_images_are_excluded_everywhere_by_default(): void
    {
        $configured = $this->image('assets/company-mark.png');
        $stock = $this->image('assets/logo.png');
        $native = $this->image('uploads/logo-674d9eab12345.png');
        $ordinary = $this->image('assets/my-logo-tour-photo.png');
        $legacyOwner = $this->image('uploads/logo-674d9eab54321.png');
        $history = $this->image('assets/previous-company-mark.png');
        $history->update(['source' => 'branding']);
        $legacyEmailLogo = $this->image('front/emailer/images/footer.png');
        $footerPhoto = $this->image('assets/footer.png');
        DB::table('basic_settings')->updateOrInsert(['name' => 'owner_image'], ['value' => $legacyOwner->path]);
        DB::table('basic_settings')->updateOrInsert(['name' => 'default_header_image'], ['value' => $legacyOwner->path]);
        DB::table('basic_settings')->updateOrInsert(['name' => 'footer-image'], ['value' => $native->path]);
        DB::table('basic_settings')->updateOrInsert(['name' => 'header_logo'], ['value' => 'https://old.test/site/assets/company-mark.png?v=1']);
        DB::table('basic_settings')->updateOrInsert(['name' => 'footer_logo'], ['value' => '']);
        $this->signIn();
        $this->getJson('/_test/media')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson('/_test/media?search=company')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/_test/media?scope=branding')->assertOk()->assertJsonPath('meta.total', 8);
        $this->getJson('/_test/media/'.$legacyEmailLogo->id)->assertNotFound();
        $this->getJson('/_test/media/'.$footerPhoto->id)->assertOk();
        $this->getJson('/_test/media/'.$configured->id)->assertNotFound();
        $this->getJson('/_test/media/'.$configured->id.'?scope=branding')->assertOk();
        $this->deleteJson('/_test/media/'.$native->id)->assertConflict();
        $placements = app(MediaPlacementIndex::class)->placements($configured);
        $this->assertSame(['Header logo', 'Footer logo'], array_column($placements, 'field_label'));
        $ownerPlacements = app(MediaPlacementIndex::class)->placements($legacyOwner);
        $this->assertCount(2, $ownerPlacements);
        $this->assertSame([null, null], array_column($ownerPlacements, 'edit_url'));
        $legacyFooter = app(MediaPlacementIndex::class)->placements($native)[0];
        $this->assertNull($legacyFooter['edit_url']);
        $this->assertStringContainsString('legacy footer logo', $legacyFooter['note']);
        foreach (['', null] as $emptyHeader) {
            DB::table('basic_settings')->where('name', 'header_logo')->update(['value' => $emptyHeader]);
            DB::table('basic_settings')->where('name', 'footer_logo')->update(['value' => null]);
            $fallback = app(MediaPlacementIndex::class)->placements($stock);
            $this->assertSame(['Header logo', 'Footer logo'], array_column($fallback, 'field_label'));
        }
    }

    public function test_unsaved_branding_upload_is_persistently_scoped_and_branding_scope_keeps_operational_images_private(): void
    {
        $proof = $this->image('uploads/proof.png');
        DB::table('booking_requests')->where('id', 1)->update(['rental_aggrement_images' => json_encode([$proof->path])]);
        $this->signIn();
        $response = $this->post('/_test/media', ['scope' => 'branding', 'image' => UploadedFile::fake()->image('new-mark.png')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.source', 'branding-upload');
        $this->getJson('/_test/media')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/_test/media?scope=branding')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $response->json('data.id'));
        $this->getJson('/_test/media/'.$proof->id.'?scope=branding')->assertNotFound();
    }

    public function test_listing_never_invokes_conservative_usage_scan_and_reports_missing_original(): void
    {
        $photo = $this->image();
        unlink($this->mediaRoot.'/'.$photo->path);
        $this->mock(MediaUsageResolver::class)->shouldNotReceive('inspect');
        $this->signIn();
        $this->getJson('/_test/media')->assertOk()->assertJsonPath('selected_category', 'all')->assertJsonPath('data.0.health.available', false);
        $this->getJson('/_test/media?category=not-a-category')->assertUnprocessable();
    }

    public function test_home_membership_tracks_featured_property_cover_and_ordered_gallery_fallback_only(): void
    {
        $cover = $this->image('assets/cover.png');
        $first = $this->image('assets/first.png');
        $second = $this->image('assets/second.png');
        DB::table('properties')->where('id', 1)->update(['is_home' => 'true', 'feature_image' => $cover->path]);
        DB::table('property_galleries')->insert([
            ['property_id' => 1, 'image' => $second->path, 'status' => 'true', 'sorting' => 2],
            ['property_id' => 1, 'image' => $first->path, 'status' => 'true', 'sorting' => 1],
        ]);
        $index = app(MediaPlacementIndex::class);
        $this->assertTrue($index->matches($cover, 'home'));
        $this->assertFalse($index->matches($first, 'home'));
        DB::table('properties')->where('id', 1)->update(['feature_image' => '']);
        $index = app(MediaPlacementIndex::class);
        $this->assertTrue($index->matches($first, 'home'));
        $this->assertFalse($index->matches($second, 'home'));
        DB::table('properties')->where('id', 1)->update(['status' => 'false']);
        $this->assertFalse(app(MediaPlacementIndex::class)->matches($first, 'home'));
    }
}
