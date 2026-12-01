<?php

namespace App\Services;

use App\Models\PropertyGallery;
use Illuminate\Http\Request;

class MediaGallery
{
    public static function attach(Request $request, int $propertyId): int
    {
        $added = 0;
        $sort = (int) PropertyGallery::where('property_id', $propertyId)->max('sorting');
        foreach ($request->attributes->get('media_gallery_paths', []) as $path) {
            if (PropertyGallery::where('property_id', $propertyId)->where('image', $path)->exists()) {
                continue;
            }
            PropertyGallery::create(['property_id' => $propertyId, 'image' => $path, 'status' => 'true', 'sorting' => ++$sort]);
            $added++;
        }
        return $added;
    }
}
