<?php

namespace App\Http\Middleware;

use App\Models\MediaAsset;
use App\Services\Media\MediaPath;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Resolve library selections before existing form handlers validate and save. */
class ResolveMediaSelections
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethod('GET') || !$request->user()) {
            return $next($request);
        }

        $bindings = $this->decode($request->input('_media_selections', []));
        $gallery = $this->decode($request->input('media_gallery_ids', []));
        $references = $this->decode($request->input('_media_references', []));
        if (!$bindings && !$gallery && !$references) {
            return $next($request);
        }
        if (count($bindings) + count($gallery) + count($references) > 300) {
            throw ValidationException::withMessages(['media' => 'Too many media selections.']);
        }

        // The same asset locks used by deletion span the content save. A stale
        // deletion cannot race with a selection being committed in another form.
        return DB::transaction(function () use ($request, $next, $bindings, $gallery, $references) {
            $ids = array_values(array_unique(array_map('intval', array_merge(array_values($bindings), $gallery, $references))));
            sort($ids);
            $assets = MediaAsset::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $library = app(\App\Services\Media\MediaLibrary::class);
            $paths = app(MediaPath::class);
            foreach ($ids as $id) {
                if ($id < 1 || !isset($assets[$id])) {
                    throw ValidationException::withMessages(['media' => 'A selected image is no longer available. Choose it again.']);
                }
                try {
                    $paths->resolve($assets[$id]->path);
                    if (!$library->isPublicAsset($assets[$id])) {
                        throw new \InvalidArgumentException('This image is not part of the public website library.');
                    }
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['media' => $e->getMessage()]);
                }
            }
            $input = $request->request->all();
            $resolved = [];
            foreach ($bindings as $field => $id) {
                if (!is_string($field) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\[[a-zA-Z0-9_]+\])*$/', $field)
                    || !preg_match('/image|logo|favicon|photo|picture|poster|background/i', $field)) {
                    throw ValidationException::withMessages(['media' => 'This field does not accept an image selection.']);
                }
                $key = str_replace(['[', ']'], ['.', ''], $field);
                if ($request->hasFile($key)) {
                    continue;
                }
                Arr::set($input, $key, $assets[(int) $id]->path);
                $resolved[$key] = $assets[(int) $id]->path;
            }
            unset($input['_media_selections'], $input['_media_references'], $input['media_gallery_ids']);
            $request->request->replace($input);
            $request->attributes->set('media_selections', $resolved);
            $request->attributes->set('media_gallery_paths', array_map(fn ($id) => $assets[(int) $id]->path, $gallery));
            return $next($request);
        });
    }

    private function decode($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            throw ValidationException::withMessages(['media' => 'Invalid media selection.']);
        }
        foreach ($value as $id) {
            if (!is_numeric($id) || (int) $id < 1) {
                throw ValidationException::withMessages(['media' => 'Invalid image identifier.']);
            }
        }
        return $value;
    }
}
