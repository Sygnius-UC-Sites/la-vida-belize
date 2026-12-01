<?php

namespace Tests\Feature\Admin;

use App\Models\MediaAsset;
use App\Models\PropertyGallery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class GalleryReplacementTest extends MediaLibraryTest
{
    private function photo(string $path): PropertyGallery
    {
        return PropertyGallery::create(['property_id' => 1, 'image' => $path, 'caption' => 'Keep this caption',
            'category' => 'bedroom', 'sorting' => 7, 'status' => 'false']);
    }

    public function test_replacement_changes_only_the_selected_photo_and_keeps_shared_original(): void
    {
        $old = $this->image('assets/shared-old.png');
        $replacement = $this->image('assets/new-photo.png');
        $photo = $this->photo($old->path);
        $shared = $this->photo($old->path);
        $this->signIn();
        $this->putJson('/admin/properties/1/gallery/'.$photo->id, ['_media_selections' => ['image' => $replacement->id]])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('image', $replacement->path)->assertJsonPath('url', asset($replacement->path));
        $this->assertDatabaseHas('property_galleries', ['id' => $photo->id, 'property_id' => 1, 'image' => $replacement->path,
            'caption' => 'Keep this caption', 'category' => 'bedroom', 'sorting' => 7, 'status' => 'false']);
        $this->assertSame($old->path, $shared->fresh()->image);
        $this->assertFileExists($this->mediaRoot.'/'.$old->path);
        $this->assertModelExists($old);
        $this->getJson('/_test/media?context=property-1&category=page')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_native_replacement_upload_is_registered_without_losing_photo_metadata(): void
    {
        $old = $this->image();
        $photo = $this->photo($old->path);
        $this->signIn();
        $response = $this->post('/admin/properties/1/gallery/'.$photo->id, ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('replacement.png', 23, 17)], ['Accept' => 'application/json'])->assertOk();
        $new = MediaAsset::where('path', $response->json('image'))->firstOrFail();
        $this->assertSame(23, $new->width);
        $this->assertSame('Keep this caption', $photo->fresh()->caption);
        $this->assertFileExists($this->mediaRoot.'/'.$new->path);
        $this->assertFileExists($this->mediaRoot.'/'.$old->path);
    }

    public function test_cross_property_ids_and_unauthenticated_replacements_are_rejected(): void
    {
        $asset = $this->image();
        $photo = $this->photo($asset->path);
        $this->putJson('/admin/properties/1/gallery/'.$photo->id, ['_media_selections' => ['image' => $asset->id]])->assertUnauthorized();
        DB::table('properties')->insert(['id' => 912, 'name' => 'Other', 'seo_url' => 'replacement-other', 'instant_booking_button' => '']);
        $this->signIn();
        $this->putJson('/admin/properties/912/gallery/'.$photo->id, ['_media_selections' => ['image' => $asset->id]])->assertNotFound();
        $this->assertSame($asset->path, $photo->fresh()->image);
    }

    public function test_unvalidated_paths_private_missing_and_deleted_assets_cannot_replace_a_photo(): void
    {
        $old = $this->image('assets/old.png');
        $private = $this->image('assets/private.png');
        $missing = $this->image('assets/missing.png');
        $deleted = $this->image('assets/deleted.png');
        $deleted->delete();
        unlink($this->mediaRoot.'/'.$missing->path);
        DB::table('booking_requests')->where('id', 1)->update(['rental_aggrement_images' => json_encode([$private->path])]);
        $photo = $this->photo($old->path);
        $this->signIn();
        $url = '/admin/properties/1/gallery/'.$photo->id;
        foreach ([$private->id, $missing->id, $deleted->id, 999999] as $id) {
            $this->putJson($url, ['_media_selections' => ['image' => $id]])->assertUnprocessable();
        }
        $this->putJson($url, ['image' => 'assets/unvalidated.png'])->assertUnprocessable();
        $this->post($url, ['_method' => 'PUT', 'image' => UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo 1;')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame($old->path, $photo->fresh()->image);
    }
}
