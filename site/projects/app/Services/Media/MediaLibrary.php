<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

class MediaLibrary
{
    private ?array $operationalPaths = null;
    private bool $operationalCoverageComplete = false;

    public function __construct(private MediaPath $paths, private MediaUsageResolver $usage) {}

    public function isPublicAsset(MediaAsset|string $asset): bool
    {
        $path = $this->paths->normalize($asset instanceof MediaAsset ? $asset->path : $asset);
        if ($path === null) {
            return false;
        }
        if ($this->operationalPaths === null) {
            $this->operationalPaths = [];
            try {
                if (!Schema::hasTable('booking_requests') || !Schema::hasColumn('booking_requests', 'rental_aggrement_images')) {
                    return false;
                }
                $columns = array_values(array_intersect(config('media-library.operational_columns'), Schema::getColumnListing('booking_requests')));
                foreach (DB::table('booking_requests')->select($columns)->cursor() as $booking) {
                    foreach ((array) $booking as $value) {
                        if (is_string($value) && $value !== '') {
                            $this->collectOperationalPaths($value);
                        }
                    }
                }
                $this->operationalCoverageComplete = true;
            } catch (Throwable $e) {
                report($e);
            }
        }
        if (!$this->operationalCoverageComplete) {
            return false;
        }
        return !isset($this->operationalPaths[$path]);
    }

    public function publicAssetIds(): array
    {
        return MediaAsset::query()->select(['id', 'path'])->get()->filter(fn ($asset) => $this->isPublicAsset($asset))->pluck('id')->all();
    }

    private function collectOperationalPaths(mixed $value): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $entry) {
                if (is_string($key)) {
                    $this->collectOperationalPaths($key);
                }
                $this->collectOperationalPaths($entry);
            }
            return;
        }
        if (!is_string($value) || $value === '') {
            return;
        }
        $json = json_decode($value, true);
        if (is_array($json) || (is_string($json) && $json !== $value)) {
            $this->collectOperationalPaths($json);
            return;
        }
        $path = $this->paths->normalize($value);
        if ($path !== null) {
            $this->operationalPaths[$path] = true;
            if (!str_contains($value, ',')) {
                return;
            }
        }
        // Historical proof columns are direct paths or JSON. Also accept
        // quoted HTML/URL lists conservatively, parsing each stored field once
        // rather than re-running a reference parser for every catalogue row.
        $roots = implode('|', array_map(fn ($root) => preg_quote(trim($root, '/'), '~'), config('media-library.roots')));
        $value = html_entity_decode(str_replace('\\/', '/', $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('~(?:https?:)?//[^\s<>"\'()]+|(?<![a-zA-Z0-9_/-])/?(?:site/)?(?:'.$roots.')/[^\s<>"\'()]+~i', $value, $matches);
        preg_match_all('~(["\'])([^"\']+)\1~s', $value, $quoted);
        foreach (array_merge($matches[0], $quoted[2]) as $candidate) {
            foreach (array_merge([$candidate], explode(',', $candidate)) as $source) {
                $source = preg_replace('/\s+\d+(?:\.\d+)?[wx]\s*$/i', '', trim($source));
                $path = $this->paths->normalize($source);
                if ($path !== null) {
                    $this->operationalPaths[$path] = true;
                }
            }
        }
    }

    public function register(string $path, string $source = 'upload'): ?MediaAsset
    {
        $path = $this->paths->normalize($path);
        if ($path === null || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'avif', 'ico'], true)) {
            return null;
        }
        if (!$this->isPublicAsset($path)) {
            return null;
        }
        $hash = hash('sha256', $path);
        // Keep deliberately deleted entries deleted even if a legacy uploader
        // puts another file at the same path later.
        $existing = MediaAsset::withTrashed()->where('path_hash', $hash)->first();
        if ($existing) {
            return $existing->trashed() ? null : $existing;
        }
        try {
            $file = $this->paths->resolve($path);
            $metadata = $this->metadata($file, true);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
        return MediaAsset::firstOrCreate(['path_hash' => $hash], array_merge($metadata, ['path' => $path, 'name' => basename($path), 'source' => $source]));
    }

    public function importExisting(): array
    {
        $counts = ['imported' => 0, 'existing' => 0, 'skipped' => 0];
        $seen = [];
        foreach (config('media-library.roots') as $root) {
            $directory = public_path($root);
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || !in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico'], true)) {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen(public_path()) + 1));
                if (isset($seen[$path])) {
                    continue;
                }
                $seen[$path] = true;
                try {
                    if (!$this->isPublicAsset($path)) {
                        $counts['skipped']++;
                        continue;
                    }
                    $canonical = $this->paths->resolve($path);
                    $hash = hash('sha256', $path);
                    if (MediaAsset::withTrashed()->where('path_hash', $hash)->exists()) {
                        $counts['existing']++;
                        continue;
                    }
                    $metadata = $this->metadata($canonical, true);
                    MediaAsset::firstOrCreate(['path_hash' => $hash], array_merge($metadata, ['path' => $path, 'name' => $file->getFilename(), 'source' => 'import']));
                    $counts['imported']++;
                } catch (\InvalidArgumentException $e) {
                    $counts['skipped']++;
                }
            }
        }
        return $counts;
    }

    public function upload(UploadedFile $image, string $source = 'upload'): MediaAsset
    {
        if (!$image->isValid() || $image->getSize() > config('media-library.max_upload_kb') * 1024) {
            throw ValidationException::withMessages(['image' => 'Upload a valid image no larger than '.config('media-library.max_upload_kb').' KB.']);
        }
        try {
            $metadata = $this->metadata($image->getRealPath());
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $directory = trim(config('media-library.upload_directory'), '/');
        $path = $directory.'/'.Str::uuid().'.'.$extensions[$metadata['mime_type']];
        if ($this->paths->normalize($path) !== $path) {
            throw new RuntimeException('The media upload directory is not an allowed public root.');
        }
        File::ensureDirectoryExists(public_path($directory));
        // Verify the destination directory before writing, including its parents.
        $expected = str_replace('\\', '/', public_path($directory));
        if (str_replace('\\', '/', (string) realpath(public_path($directory))) !== $expected) {
            throw new RuntimeException('The media upload directory may not contain symlinks.');
        }
        $image->move(public_path($directory), basename($path));
        try {
            return MediaAsset::create(array_merge($metadata, [
                'path' => $path, 'path_hash' => hash('sha256', $path),
                'name' => Str::limit(basename(str_replace('\\', '/', $image->getClientOriginalName())), 240, ''), 'source' => $source,
            ]));
        } catch (Throwable $e) {
            unlink($this->paths->resolve($path));
            throw $e;
        }
    }

    public function present(MediaAsset $asset): array
    {
        return array_merge($asset->only(['id', 'path', 'name', 'mime_type', 'size', 'width', 'height', 'source', 'created_at']), ['url' => asset($asset->path)]);
    }

    public function delete(MediaAsset $asset): array
    {
        return DB::transaction(function () use ($asset) {
            $asset = MediaAsset::whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            if (!$this->isPublicAsset($asset)) {
                return ['deleted' => false, 'usage' => ['complete' => false, 'used' => true, 'usages' => [], 'errors' => ['This image is reserved for operational records.']]];
            }
            $usage = $this->usage->inspect($asset);
            if (!$usage['complete'] || $usage['used']) {
                return ['deleted' => false, 'usage' => $usage];
            }
            try {
                $file = $this->paths->resolve($asset->path);
                // A replaced file must be reclassified, never removed using stale
                // catalogue metadata. Missing files similarly remain protected.
                if (!hash_equals($asset->sha256, (string) hash_file('sha256', $file))) {
                    throw new \InvalidArgumentException('The original image has changed since import.');
                }
            } catch (\InvalidArgumentException $e) {
                $usage['complete'] = false;
                $usage['errors'][] = $e->getMessage();
                return ['deleted' => false, 'usage' => $usage];
            }
            // Persist the tombstone first, so an unavailable filesystem cannot
            // cause a future import to resurrect a deliberately removed asset.
            $asset->delete();
            if (!unlink($file)) {
                throw new RuntimeException('The image could not be removed.');
            }
            return ['deleted' => true, 'usage' => $usage];
        });
    }

    private function metadata(string $file, bool $trustedExisting = false): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        $dimensions = @getimagesize($file);
        $rasterTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if ($trustedExisting) {
            $rasterTypes = array_merge($rasterTypes, ['image/avif', 'image/x-icon', 'image/vnd.microsoft.icon']);
        }
        if ($trustedExisting && in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'], true)
            && preg_match('/<svg\b/i', (string) file_get_contents($file))) {
            $mime = 'image/svg+xml';
            $dimensions = null;
        } elseif (!$dimensions || !in_array($mime, $rasterTypes, true)
            || (($dimensions['mime'] ?? null) !== $mime && !in_array($mime, ['image/x-icon', 'image/vnd.microsoft.icon'], true))) {
            throw new \InvalidArgumentException('Choose a JPEG, PNG, WebP, or GIF image. SVG uploads are not accepted.');
        }
        if ($dimensions && ($dimensions[0] > config('media-library.max_dimension') || $dimensions[1] > config('media-library.max_dimension'))) {
            throw new \InvalidArgumentException('The image dimensions are too large.');
        }
        return ['mime_type' => $mime, 'size' => filesize($file), 'width' => $dimensions[0] ?? null, 'height' => $dimensions[1] ?? null, 'sha256' => hash_file('sha256', $file)];
    }
}
