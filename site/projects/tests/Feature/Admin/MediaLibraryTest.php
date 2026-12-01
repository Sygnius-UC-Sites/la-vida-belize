<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\MediaLibraryController;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Media\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    protected string $mediaRoot;
    private string $originalPublicPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPublicPath = public_path();
        $this->mediaRoot = sys_get_temp_dir().'/brad-media-'.Str::uuid();
        File::ensureDirectoryExists($this->mediaRoot.'/assets');
        File::ensureDirectoryExists($this->mediaRoot.'/sources');
        $this->app->usePublicPath($this->mediaRoot);
        config(['media-library.reference_roots' => [$this->mediaRoot.'/sources']]);
        // Test the handlers with the same session/auth conventions as production.
        Route::middleware(['web', 'auth'])->prefix('_test/media')->group(function () {
            Route::get('/', [MediaLibraryController::class, 'index']);
            Route::post('/', [MediaLibraryController::class, 'store']);
            Route::get('/{id}', [MediaLibraryController::class, 'show']);
            Route::delete('/{id}', [MediaLibraryController::class, 'destroy']);
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->originalPublicPath)) {
            $this->app->usePublicPath($this->originalPublicPath);
        }
        if (isset($this->mediaRoot) && str_starts_with($this->mediaRoot, sys_get_temp_dir().'/brad-media-')) {
            File::deleteDirectory($this->mediaRoot);
        }
        parent::tearDown();
    }

    protected function image(string $path = 'assets/photo.png'): MediaAsset
    {
        File::ensureDirectoryExists(dirname($this->mediaRoot.'/'.$path));
        $fixture = UploadedFile::fake()->image('photo.png', 20, 10);
        copy($fixture->getRealPath(), $this->mediaRoot.'/'.$path);
        return app(MediaLibrary::class)->register($path, 'import');
    }

    protected function signIn(): void
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_library_handlers_require_authentication(): void
    {
        $asset = $this->image();
        $this->getJson('/_test/media')->assertUnauthorized();
        $this->getJson('/_test/media/'.$asset->id)->assertUnauthorized();
        $this->postJson('/_test/media')->assertUnauthorized();
        $this->deleteJson('/_test/media/'.$asset->id)->assertUnauthorized();
    }

    public function test_import_is_idempotent_and_includes_existing_svg_but_excludes_guest_signatures(): void
    {
        $this->image();
        file_put_contents($this->mediaRoot.'/assets/favicon.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"><path d="M0 0h16v16H0z"/></svg>');
        File::ensureDirectoryExists($this->mediaRoot.'/uploads/signature');
        copy($this->mediaRoot.'/assets/photo.png', $this->mediaRoot.'/uploads/signature/guest.png');
        $library = app(MediaLibrary::class);
        $first = $library->importExisting();
        $second = $library->importExisting();
        $this->assertSame(1, $first['imported']);
        $this->assertSame(0, $second['imported']);
        $this->assertSame(2, MediaAsset::count());
        $this->assertSame('image/svg+xml', MediaAsset::where('path', 'assets/favicon.svg')->first()->mime_type);
    }

    public function test_uploads_with_the_same_name_have_unique_paths_and_real_metadata(): void
    {
        $this->signIn();
        $first = $this->post('/_test/media', ['image' => UploadedFile::fake()->image('shared.png', 25, 15)], ['Accept' => 'application/json'])->assertCreated();
        $second = $this->post('/_test/media', ['image' => UploadedFile::fake()->image('shared.png', 25, 15)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertNotSame($first->json('data.path'), $second->json('data.path'));
        $first->assertJsonPath('data.width', 25)->assertJsonPath('data.height', 15)->assertJsonPath('data.name', 'shared.png');
        $this->assertFileExists($this->mediaRoot.'/'.$first->json('data.path'));
        $this->getJson('/_test/media?search=shared')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_svg_disguised_files_oversized_and_huge_dimension_uploads_are_rejected(): void
    {
        $this->signIn();
        foreach ([
            UploadedFile::fake()->createWithContent('unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
            UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo 1;'),
            UploadedFile::fake()->create('large.png', 10241, 'image/png'),
        ] as $file) {
            $this->post('/_test/media', ['image' => $file], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        config(['media-library.max_dimension' => 30]);
        $this->post('/_test/media', ['image' => UploadedFile::fake()->image('wide.png', 31, 1)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(0, MediaAsset::count());
    }

    public function test_unused_image_deletes_and_import_never_revives_tombstone(): void
    {
        $asset = $this->image();
        $bytes = file_get_contents($this->mediaRoot.'/'.$asset->path);
        $this->signIn();
        $this->deleteJson('/_test/media/'.$asset->id)->assertOk();
        $this->assertFileDoesNotExist($this->mediaRoot.'/'.$asset->path);
        $this->assertSoftDeleted($asset);
        file_put_contents($this->mediaRoot.'/'.$asset->path, $bytes);
        app(MediaLibrary::class)->importExisting();
        $this->assertSame(0, MediaAsset::count());
        $this->assertNull(app(MediaLibrary::class)->register($asset->path));
    }

    public function test_missing_or_changed_originals_are_protected(): void
    {
        $asset = $this->image();
        $this->signIn();
        file_put_contents($this->mediaRoot.'/'.$asset->path, 'changed');
        $this->deleteJson('/_test/media/'.$asset->id)->assertConflict()->assertJsonPath('usage.complete', false);
        unlink($this->mediaRoot.'/'.$asset->path);
        $this->deleteJson('/_test/media/'.$asset->id)->assertConflict();
        $this->assertModelExists($asset);
    }

    public function test_catalogue_path_traversal_is_never_deleted(): void
    {
        $asset = $this->image();
        $asset->update(['path' => 'assets/../assets/photo.png']);
        $this->signIn();
        $this->deleteJson('/_test/media/'.$asset->id)->assertNotFound();
        $this->assertFileExists($this->mediaRoot.'/assets/photo.png');
    }

    public function test_operational_booking_images_are_hidden_even_when_already_catalogued(): void
    {
        $asset = $this->image('uploads/cms/guest-proof.png');
        \Illuminate\Support\Facades\DB::table('booking_requests')->where('id', 1)->update(['rental_aggrement_images' => json_encode(['nested' => ['uploads//cms/guest-proof.png' => ['caption' => 'Guest proof']]])]);
        $other = $asset->replicate();
        $other->path = 'uploads/booking-enquiries/booking.png';
        $other->path_hash = hash('sha256', $other->path);
        $other->save();
        $library = app(MediaLibrary::class);
        $this->assertFalse($library->isPublicAsset($asset));
        $this->assertFalse($library->isPublicAsset($other));
        $this->assertNull($library->register($asset->path));
        $this->assertNull($library->register($other->path));
        $this->assertFalse($library->delete($asset)['deleted']);
        $this->signIn();
        $this->getJson('/_test/media')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/_test/media/'.$asset->id)->assertNotFound();
        $this->deleteJson('/_test/media/'.$asset->id)->assertNotFound();
        $library->importExisting();
        $this->assertFileExists($this->mediaRoot.'/'.$asset->path);
    }
}
