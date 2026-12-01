<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Services\Media\MediaLibrary;
use App\Services\Media\MediaPlacementIndex;
use App\Services\Media\MediaUsageResolver;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class MediaLibraryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, MediaLibrary $library, MediaPlacementIndex $placements)
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:200'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'scope' => ['nullable', 'in:website,branding'], 'category' => ['nullable', 'string', 'max:100'],
            'context' => ['nullable', 'string', 'max:100', 'regex:/^(?:new|assets|(?:cms|property|attraction|attraction-category|testimonial|location|our-team|pms-property|pms-room)-[1-9][0-9]*)$/']]);
        $context = $validated['context'] ?? null;
        abort_if($context !== null && $placements->contextLabel($context) === null, 422, 'Choose an available media context.');
        $assets = MediaAsset::query()->orderByDesc('id')->get()->filter(fn ($asset) => $library->isPublicAsset($asset)
            && (($validated['scope'] ?? 'website') === 'branding' || !$placements->isBranding($asset)));
        if (filled($validated['search'] ?? null)) {
            $term = mb_strtolower($validated['search']);
            $assets = $assets->filter(fn ($asset) => str_contains(mb_strtolower($asset->name.' '.$asset->path.' '.implode(' ', array_column($placements->placements($asset), 'label'))), $term));
        }
        $categories = $placements->facets($assets, $context);
        $category = $validated['category'] ?? 'all';
        abort_unless(in_array($category, array_column($categories, 'id'), true), 422, 'Choose an available media category.');
        $assets = $assets->filter(fn ($asset) => $placements->matches($asset, $category, $context))->values();
        $page = $validated['page'] ?? 1;
        $perPage = $validated['per_page'] ?? 48;
        $paginator = new LengthAwarePaginator($assets->forPage($page, $perPage)->values(), $assets->count(), $perPage, $page);
        return response()->json(['data' => $paginator->getCollection()->map(fn ($asset) => $placements->present($asset, $library)),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
            'categories' => $categories, 'selected_category' => $category, 'context' => $context]);
    }

    public function show(Request $request, int $id, MediaLibrary $library, MediaUsageResolver $usage, MediaPlacementIndex $placements)
    {
        $request->validate(['scope' => ['nullable', 'in:website,branding']]);
        $asset = MediaAsset::findOrFail($id);
        abort_unless($library->isPublicAsset($asset), 404);
        abort_if($request->input('scope', 'website') !== 'branding' && $placements->isBranding($asset), 404);
        return response()->json(['data' => $placements->present($asset, $library), 'usage' => $usage->inspect($asset)]);
    }

    public function store(Request $request, MediaLibrary $library)
    {
        $request->validate(['image' => ['required', 'file', 'max:'.config('media-library.max_upload_kb')], 'scope' => ['nullable', 'in:website,branding']]);
        $asset = $library->upload($request->file('image'), $request->input('scope') === 'branding' ? 'branding-upload' : 'upload');
        return response()->json(['data' => app(MediaPlacementIndex::class)->present($asset, $library)], 201);
    }

    public function destroy(int $id, MediaLibrary $library, MediaPlacementIndex $placements)
    {
        $asset = MediaAsset::findOrFail($id);
        abort_unless($library->isPublicAsset($asset), 404);
        if ($placements->isBranding($asset)) {
            return response()->json(['message' => 'Manage logos and browser icons in Settings → Branding.'], 409);
        }
        $result = $library->delete($asset);
        if (!$result['deleted']) {
            return response()->json(['message' => 'This image is in use or its usage could not be verified.', 'usage' => $result['usage']], 409);
        }
        return response()->json(['message' => 'Image deleted.']);
    }
}
