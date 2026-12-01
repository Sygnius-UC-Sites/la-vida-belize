<?php

namespace Tests\Feature\Admin;

use App\Models\Cms;
use Illuminate\Support\Facades\DB;

class PagePickerContextTest extends MediaLibraryTest
{
    public function test_this_page_is_exact_even_when_cms_pages_share_a_category_and_name(): void
    {
        $first = $this->image('assets/first-page.png');
        $second = $this->image('assets/second-page.png');
        $one = Cms::create(['name' => 'Same page name', 'seo_url' => 'picker-first', 'templete' => 'picker-legacy', 'inner_banner_image' => $first->path]);
        $two = Cms::create(['name' => 'Same page name', 'seo_url' => 'picker-second', 'templete' => 'picker-legacy', 'inner_banner_image' => $second->path]);
        $this->signIn();
        $response = $this->getJson('/_test/media?context=cms-'.$one->id.'&category=page')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('categories.0.id', 'page')->assertJsonPath('categories.0.label', 'This page');
        $facets = array_column($response->json('categories'), null, 'id');
        $this->assertSame(2, $facets['pages']['count']);
        $this->getJson('/_test/media?context=cms-'.$two->id.'&category=page')->assertOk()->assertJsonPath('data.0.id', $second->id);
        $one->update(['inner_banner_image' => $second->path]);
        $this->getJson('/_test/media?context=cms-'.$one->id.'&category=page')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $second->id);
    }

    public function test_effective_cms_defaults_and_explicit_empty_overrides_define_this_page(): void
    {
        $default = $this->image('assets/hero-poster.webp');
        $override = $this->image('assets/override.png');
        $page = Cms::create(['name' => 'Home', 'seo_url' => 'picker-home', 'templete' => 'home', 'publish' => 'published']);
        $this->signIn();
        $url = '/_test/media?context=cms-'.$page->id.'&category=page';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $default->id);
        $page->update(['brad_content' => ['content_002' => $override->path]]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $override->id);
        $page->update(['brad_content' => ['content_002' => '']]);
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('categories.0.count', 0);
    }

    public function test_property_context_uses_its_current_name_and_includes_its_gallery(): void
    {
        $cover = $this->image('assets/property-cover.png');
        $gallery = $this->image('assets/property-gallery.png');
        $this->image('assets/unrelated.png');
        DB::table('properties')->where('id', 1)->update(['name' => 'Renamed Villa', 'feature_image' => $cover->path]);
        DB::table('property_galleries')->insert(['property_id' => 1, 'image' => $gallery->path]);
        $this->signIn();
        $this->getJson('/_test/media?context=property-1&category=page')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('categories.0.label', 'Renamed Villa');
        $this->getJson('/_test/media?context=property-1&category=all')->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function test_other_image_editor_contexts_do_not_expand_to_their_broad_categories(): void
    {
        $this->signIn();
        foreach (['attractions' => 'attraction', 'attraction_categories' => 'attraction-category', 'testimonials' => 'testimonial', 'locations' => 'location', 'our_teams' => 'our-team'] as $table => $context) {
            $selected = $this->image('assets/'.$context.'.png');
            $other = $this->image('assets/'.$context.'-other.png');
            $slug = in_array($table, ['testimonials', 'our_teams'], true) ? [] : ['seo_url' => 'selected-'.$context, 'templete' => 'default'];
            $id = DB::table($table)->insertGetId(['name' => 'Selected '.$context, 'image' => $selected->path] + $slug);
            $slug = in_array($table, ['testimonials', 'our_teams'], true) ? [] : ['seo_url' => 'other-'.$context, 'templete' => 'default'];
            DB::table($table)->insert(['name' => 'Other '.$context, 'image' => $other->path] + $slug);
            $this->getJson('/_test/media?context='.$context.'-'.$id.'&category=page')->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $selected->id);
        }
    }

    public function test_new_and_assets_contexts_keep_empty_states_and_privacy_scope(): void
    {
        $owner = $this->image('assets/owner-photo.png');
        $logo = $this->image('assets/logo.png');
        $proof = $this->image('assets/private-proof.png');
        DB::table('basic_settings')->updateOrInsert(['name' => 'owner_image'], ['value' => $owner->path]);
        DB::table('booking_requests')->where('id', 1)->update(['rental_aggrement_images' => json_encode([$proof->path])]);
        DB::table('basic_settings')->updateOrInsert(['name' => 'default_header_image'], ['value' => $proof->path]);
        $this->signIn();
        $this->getJson('/_test/media?context=new&category=page')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('categories.0.count', 0);
        $this->getJson('/_test/media?context=assets&category=page')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $owner->id);
        $this->getJson('/_test/media?context=assets&category=page&scope=branding')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/_test/media?context=new&category=all')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_pms_banner_contexts_use_the_exact_owner_without_core_property_id_collisions(): void
    {
        $propertyBanner = $this->image('assets/pms-property-banner.png');
        $roomBanner = $this->image('assets/pms-room-banner.png');
        $coreSpace = $this->image('assets/core-property-space.png');
        DB::table('pms_properties')->insert(['id' => 1, 'name' => 'PMS Property', 'banner_image' => $propertyBanner->path]);
        DB::table('pms_rooms')->insert(['id' => 1, 'name' => 'PMS Room', 'banner_image' => $roomBanner->path]);
        DB::table('property_spaces')->insert(['property_id' => 1, 'space_name' => 'Core patio', 'space_image' => $coreSpace->path]);
        $this->signIn();
        $this->getJson('/_test/media?context=pms-property-1&category=page')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $propertyBanner->id)
            ->assertJsonPath('data.0.placements.0.edit_url', url('admin/pms_properties/1/edit').'?media_field=banner_image');
        $this->getJson('/_test/media?context=pms-room-1&category=page')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $roomBanner->id)
            ->assertJsonPath('data.0.placements.0.edit_url', url('admin/pms_rooms/1/edit').'?media_field=banner_image');
        $this->getJson('/_test/media?context=property-1&category=page')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $coreSpace->id);
        $this->getJson('/_test/media?context=pms-room-999999&category=page')->assertUnprocessable();
    }

    public function test_pms_banner_library_selection_saves_and_refreshes_in_its_exact_context(): void
    {
        $old = $this->image('assets/pms-old-banner.png');
        $replacement = $this->image('assets/pms-replacement.png');
        $private = $this->image('assets/pms-private-proof.png');
        DB::table('booking_requests')->where('id', 1)->update(['rental_aggrement_images' => json_encode([$private->path])]);
        $this->signIn();
        foreach (['pms_properties' => 'pms-property', 'pms_rooms' => 'pms-room'] as $table => $context) {
            $slug = 'selection-'.$context;
            $id = DB::table($table)->insertGetId(['name' => 'Selected '.$context, 'seo_url' => $slug, 'banner_image' => $old->path]);
            $url = '/admin/'.$table.'/'.$id;
            $this->put($url, ['seo_url' => $slug, '_media_selections' => json_encode(['banner_image' => $replacement->id])])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas($table, ['id' => $id, 'banner_image' => $replacement->path]);
            $this->getJson('/_test/media?context='.$context.'-'.$id.'&category=page')->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $replacement->id);
            $this->putJson($url, ['seo_url' => $slug, '_media_selections' => ['banner_image' => $private->id]])->assertUnprocessable();
            $this->assertDatabaseHas($table, ['id' => $id, 'banner_image' => $replacement->path]);
        }
        $this->assertFileExists($this->mediaRoot.'/'.$old->path);
    }

    public function test_unknown_or_malformed_contexts_and_page_without_context_are_rejected(): void
    {
        $this->signIn();
        foreach (['property-99999999', 'cms-99999999', 'attraction-99999999', 'cms-0', 'property-1/traversal', 'pages', 'cms-1.1'] as $context) {
            $this->getJson('/_test/media?context='.urlencode($context).'&category=page')->assertUnprocessable();
        }
        $this->getJson('/_test/media?category=page')->assertUnprocessable();
        $this->getJson('/_test/media')->assertOk()->assertJsonPath('selected_category', 'all');
    }
}
