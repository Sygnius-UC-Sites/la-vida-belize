<?php

namespace Tests\Feature\Admin;

use App\Models\MediaAsset;
use App\Services\Media\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class BrandingMediaIntegrationTest extends MediaLibraryTest
{
    public function test_empty_legacy_logo_settings_use_the_default_logo(): void
    {
        DB::table('basic_settings')->updateOrInsert(['name'=>'header_logo'],['value'=>null]);
        DB::table('basic_settings')->updateOrInsert(['name'=>'footer_logo'],['value'=>'']);
        $this->get('/')->assertOk()->assertSee(asset('assets/logo.png'))
            ->assertDontSee('class="logo-mark" src=""', false);
    }

    public function test_native_logo_upload_updates_public_and_admin_branding_only(): void
    {
        $this->signIn();
        $this->post('/admin/setting', ['header_logo'=>UploadedFile::fake()->image('client-logo.png',64,64)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $path=DB::table('basic_settings')->where('name','header_logo')->value('value');
        $asset=MediaAsset::where('path',$path)->firstOrFail();
        $this->assertFileExists($this->mediaRoot.'/'.$path);
        $this->assertSame('branding',$asset->source);
        $this->get('/')->assertOk()->assertSee(asset($path));
        $this->get('/admin/setting?tab=branding')->assertOk()->assertSee(asset($path))
            ->assertSee('id="header_logo"',false)->assertSee('data-media-scope="branding"',false);
        $this->getJson('/admin/media-library?category=all')->assertOk()->assertJsonPath('meta.total',0);
        $this->getJson('/admin/media-library?scope=branding')->assertOk()->assertJsonPath('data.0.id',$asset->id);
        $this->post('/admin/setting',['header_logo'=>UploadedFile::fake()->create('broken-logo.png',1,'text/plain')])
            ->assertSessionHasErrors('header_logo');
        $this->assertSame($path,DB::table('basic_settings')->where('name','header_logo')->value('value'));
    }

    public function test_reused_logos_remain_branding_after_replacement_and_footer_clear(): void
    {
        $this->signIn();
        $first=$this->image('assets/identity-one.png');
        $second=$this->image('assets/identity-two.png');
        $photo=$this->image('assets/garden-photo.png');
        foreach ([$first,$second] as $asset) {
            $this->post('/admin/setting',['_media_selections'=>json_encode(['header_logo'=>$asset->id])])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post('/admin/setting',['_media_selections'=>json_encode(['footer_logo'=>$first->id])])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee(asset($first->path))->assertSee(asset($second->path));
        $this->post('/admin/setting',['remove_footer_logo'=>'1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(DB::table('basic_settings')->where('name','footer_logo')->value('value'));
        $this->assertSame('branding',$first->fresh()->source);
        $this->assertSame('branding',$second->fresh()->source);
        $this->getJson('/admin/media-library?category=all')->assertOk()->assertJsonPath('meta.total',1)
            ->assertJsonPath('data.0.id',$photo->id);
        $this->assertFileExists($this->mediaRoot.'/'.$first->path);
    }

    public function test_non_branding_settings_uploads_stay_available_as_photographs(): void
    {
        $this->signIn();
        $this->post('/admin/setting',['owner_image'=>UploadedFile::fake()->image('owner-photo.png',40,40)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $path=DB::table('basic_settings')->where('name','owner_image')->value('value');
        $asset=MediaAsset::where('path',$path)->firstOrFail();
        $this->assertSame('upload',$asset->source);
        $this->assertStringNotContainsString('logo-',basename($path));
        $this->getJson('/admin/media-library')->assertOk()->assertJsonPath('meta.total',1)->assertJsonPath('data.0.id',$asset->id);
    }
}
