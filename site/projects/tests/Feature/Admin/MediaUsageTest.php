<?php

namespace Tests\Feature\Admin;

use App\Services\Media\MediaLibrary;
use App\Services\Media\MediaPath;
use App\Services\Media\MediaUsageResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MediaUsageTest extends MediaLibraryTest
{
    public function test_draft_rich_text_json_and_global_settings_all_protect_shared_images(): void
    {
        $asset = $this->image();
        DB::table('cms')->insert([
            'name' => 'Draft page', 'seo_url' => 'media-test-draft', 'templete' => 'home',
            'publish' => 'draft', 'longDescription' => '<img src="https://old-domain.test/site/assets/photo.png?v=3">',
        ]);
        DB::table('properties')->where('id', 1)->update([
            'detail_gallery_images' => json_encode([['image' => '/assets/photo.png?width=600']]),
            'detail_highlights' => json_encode(['nested' => ['assets/photo.png' => ['caption' => 'Photo used as a key']]]),
        ]);
        DB::table('basic_settings')->insert(['name' => 'media-test-global', 'value' => json_encode(['logo' => '/assets/photo.png'])]);
        $usage = app(MediaUsageResolver::class)->inspect($asset);
        $this->assertTrue($usage['complete'], json_encode($usage['errors']));
        $this->assertTrue($usage['used']);
        $this->assertContains('cms', array_column($usage['usages'], 'table'));
        $this->assertContains('properties', array_column($usage['usages'], 'table'));
        $this->assertContains('basic_settings', array_column($usage['usages'], 'table'));
        $this->assertContains('detail_highlights', array_column($usage['usages'], 'field'));
        $this->signIn();
        $this->deleteJson('/_test/media/'.$asset->id)->assertConflict()->assertJsonPath('usage.used', true);
        $this->assertFileExists($this->mediaRoot.'/'.$asset->path);
        // Detaching one owner cannot destroy the image still used by others.
        DB::table('properties')->where('id', 1)->update(['detail_gallery_images' => null]);
        $this->assertFalse(app(MediaLibrary::class)->delete($asset)['deleted']);
    }

    public function test_disabled_gallery_rows_and_ordinary_text_columns_are_scanned(): void
    {
        $asset = $this->image();
        DB::table('property_galleries')->insert(['property_id' => 1, 'image' => 'assets/photo.png', 'status' => 'false']);
        DB::table('properties')->where('id', 1)->update(['subtitle' => '<img src="/assets/photo.png">']);
        $usage = app(MediaUsageResolver::class)->inspect($asset);
        $this->assertContains('property_galleries', array_column($usage['usages'], 'table'));
        $this->assertContains('subtitle', array_column($usage['usages'], 'field'));
    }

    public function test_template_and_css_references_are_checked_without_basename_collisions(): void
    {
        $asset = $this->image();
        file_put_contents($this->mediaRoot.'/sources/home.blade.php', "<img src=\"{{ asset('assets/photo.png') }}\">");
        file_put_contents($this->mediaRoot.'/sources/site.css', "body { background: url('../assets/photo.png?v=2') }");
        file_put_contents($this->mediaRoot.'/sources/slideshow.js', "const image = new Image(); image.src = '/assets/photo.png';");
        $usage = app(MediaUsageResolver::class)->inspect($asset);
        $this->assertCount(3, $usage['usages']);
        $resolver = app(MediaUsageResolver::class);
        foreach (['assets/other-photo.png', '/assets/photo.png.bak', 'https://example.test/assets/somephoto.png'] as $other) {
            $this->assertFalse($resolver->references($other, 'assets/photo.png'), $other);
        }
        $this->assertTrue($resolver->references('{"content":[{"src":"https:\\/\\/old.test\\/assets\\/photo.png?x=2"}]}', 'assets/photo.png'));
        $this->assertTrue($resolver->references('<img src="/assets/photo%2Epng?x=1&amp;y=2">', 'assets/photo.png'));
        $this->assertTrue($resolver->references('<img src="/assets/room photo.png">', 'assets/room photo.png'));
        $this->assertTrue($resolver->references("\x96 <img src=\"/assets/photo.png\">", 'assets/photo.png'));
        $this->assertTrue($resolver->references('{"assets/photo.png":{"caption":"x"}}', 'assets/photo.png'));
        $this->assertTrue($resolver->references('{"nested":{"assets/photo.png":{"caption":"x"}}}', 'assets/photo.png'));
        $this->assertTrue($resolver->references('<img src=//example.test/assets/photo.png>', 'assets/photo.png'));
        $this->assertTrue($resolver->references('<img srcset="assets/photo.png,assets/other.png">', 'assets/photo.png'));
        $this->assertTrue($resolver->references('<img srcset="assets/other.png,assets/photo.png">', 'assets/photo.png'));
    }

    public function test_details_preserve_canonical_url_and_deletion_rechecks_after_unused_preview(): void
    {
        $asset = $this->image();
        $this->signIn();
        $this->getJson('/_test/media/'.$asset->id)->assertOk()
            ->assertJsonPath('data.id', $asset->id)
            ->assertJsonPath('data.path', 'assets/photo.png')
            ->assertJsonPath('data.url', asset('assets/photo.png'))
            ->assertJsonPath('usage.complete', true)
            ->assertJsonPath('usage.used', false);
        DB::table('basic_settings')->insert(['name' => 'media-after-preview', 'value' => 'assets/photo.png']);
        $this->deleteJson('/_test/media/'.$asset->id)->assertConflict()->assertJsonPath('usage.used', true);
        $this->assertFileExists($this->mediaRoot.'/'.$asset->path);
        $this->assertModelExists($asset);
    }

    public function test_unclassified_tables_missing_core_tables_and_unreadable_sources_fail_closed(): void
    {
        $asset = $this->image();
        Schema::create('future_content', fn (Blueprint $table) => $table->text('draft'));
        try {
            $result = app(MediaLibrary::class)->delete($asset);
            $this->assertFalse($result['deleted']);
            $this->assertFalse($result['usage']['complete']);
        } finally {
            Schema::drop('future_content');
        }
        config(['media-library.required_tables' => ['missing_content_table']]);
        $this->assertFalse(app(MediaLibrary::class)->delete($asset)['usage']['complete']);
        config(['media-library.required_tables' => [], 'media-library.reference_roots' => [$this->mediaRoot.'/missing-source']]);
        $this->assertFalse(app(MediaLibrary::class)->delete($asset)['usage']['complete']);
        $this->assertFileExists($this->mediaRoot.'/'.$asset->path);
    }

    public function test_relative_css_html_and_srcset_paths_resolve_from_public_source_files(): void
    {
        $hero = $this->image('front/images/property/hero.png');
        $logo = $this->image('front/emailer/images/logo.png');
        $phone = $this->image('front/emailer/images/phone.png');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($this->mediaRoot.'/front/css');
        file_put_contents($this->mediaRoot.'/front/css/property.css', 'body { background:url(../images/property/hero.png); }');
        file_put_contents($this->mediaRoot.'/front/emailer/index.html', '<img src="./images/logo.png"><img srcset="./images/logo.png 1x,./images/phone.png 2x">');
        config(['media-library.reference_roots' => [$this->mediaRoot.'/front/css', $this->mediaRoot.'/front/emailer']]);
        foreach ([$hero, $logo, $phone] as $asset) {
            $usage = app(MediaUsageResolver::class)->inspect($asset);
            $this->assertTrue($usage['complete'], json_encode($usage));
            $this->assertTrue($usage['used'], $asset->path);
            $this->assertFalse(app(MediaLibrary::class)->delete($asset)['deleted']);
            $this->assertFileExists($this->mediaRoot.'/'.$asset->path);
        }
    }

    public function test_path_normalization_rejects_traversal_and_nonpublic_locations(): void
    {
        $paths = app(MediaPath::class);
        $this->assertSame('assets/photo.png', $paths->normalize('https://old.test/site/assets/photo.png?v=2#x'));
        $this->assertSame('uploads/photo.png', $paths->normalize('uploads//photo.png'));
        $this->assertTrue(app(MediaUsageResolver::class)->references('uploads//photo.png', 'uploads/photo.png'));
        foreach (['../assets/photo.png', 'assets/../secret.png', 'assets/%2e%2e/secret.png', 'uploads/signature/guest.png', 'storage/private.png', 'data:image/png;base64,abc', 'C:\\private.png'] as $path) {
            $this->assertNull($paths->normalize($path), $path);
        }
    }
}
