<?php

namespace App\Services\Media;

use InvalidArgumentException;

class MediaPath
{
    public function normalize(string $value): ?string
    {
        $value = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(['\\/', '\\'], '/', $value);
        if (preg_match('~^(?:https?:)?//~i', $value)) {
            $value = parse_url(str_starts_with($value, '//') ? 'https:'.$value : $value, PHP_URL_PATH) ?: '';
        } elseif (preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) {
            return null;
        }
        $value = rawurldecode(explode('#', explode('?', $value, 2)[0], 2)[0]);
        if (str_contains($value, "\0") || str_contains($value, '\\')) {
            return null;
        }
        $value = ltrim(preg_replace('~/+~', '/', $value), '/');
        $base = trim((string) parse_url(config('app.url'), PHP_URL_PATH), '/');
        if ($base !== '' && str_starts_with($value, $base.'/')) {
            $value = substr($value, strlen($base) + 1);
        }
        if (str_starts_with($value, 'site/')) {
            $value = substr($value, 5);
        }
        $parts = explode('/', $value);
        if (array_intersect($parts, ['..', '.']) || preg_match('~[\x00-\x1f<>:"|?*]~', $value)) {
            return null;
        }
        foreach (config('media-library.roots', []) as $root) {
            if (str_starts_with($value, trim($root, '/').'/')) {
                foreach ($parts as $part) {
                    if (in_array(strtolower($part), config('media-library.excluded_segments', []), true)) {
                        return null;
                    }
                }
                return $value;
            }
        }
        return null;
    }

    public function resolve(string $path): string
    {
        $normalized = $this->normalize($path);
        if ($normalized === null || $normalized !== $path) {
            throw new InvalidArgumentException('The image path is outside the media library.');
        }
        $base = realpath(public_path());
        $resolved = realpath(public_path($path));
        if ($base === false || $resolved === false || !is_file($resolved)) {
            throw new InvalidArgumentException('The original image is missing.');
        }
        $base = str_replace('\\', '/', $base);
        $resolved = str_replace('\\', '/', $resolved);
        if (!str_starts_with($resolved, $base.'/')) {
            throw new InvalidArgumentException('The image resolves outside the public directory.');
        }
        foreach (config('media-library.roots') as $root) {
            $allowed = $base.'/'.trim($root, '/');
            if (str_starts_with($resolved, $allowed.'/')) {
                // Symlinks inside a root can point into another allowed root. Only
                // accept the exact canonical target corresponding to this path.
                if ($resolved !== $base.'/'.$path) {
                    throw new InvalidArgumentException('Linked media files cannot be deleted.');
                }
                return $resolved;
            }
        }
        throw new InvalidArgumentException('The image resolves outside the allowed media roots.');
    }
}
