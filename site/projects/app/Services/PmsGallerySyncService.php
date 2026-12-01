<?php

namespace App\Services;

use App\Models\Pms\PmsRoom;
use App\Models\Pms\HostawayData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Append source photos without replacing any client-managed gallery content. */
class PmsGallerySyncService
{
    /** Only authoritative PMS identities are eligible; names and slugs never match. */
    public function linkedPropertyIds(PmsRoom $room): array
    {
        $provider = (string) $room->pms_source;
        if ($provider === '' || (string) $room->pms_room_id === '') {
            return [];
        }

        $externalIds = [(string) $room->pms_room_id];
        // A property ID identifies a room only when that PMS property has one room.
        if (PmsRoom::where('pms_source', $provider)
            ->where('pms_property_id', $room->pms_property_id)->count() === 1) {
            $externalIds[] = (string) $room->pms_property_id;
        }
        $linkIds = Schema::hasTable('pms_property_links')
            ? DB::table('pms_property_links')->where('provider_slug', $provider)
                ->whereIn('external_id', $externalIds)->pluck('cms_property_id')->all()
            : [];

        $properties = DB::table('properties')->where(function ($query) use ($room, $provider, $externalIds, $linkIds) {
            $query->where('pms_room_id', $room->id)
                ->orWhere(function ($legacy) use ($provider, $externalIds) {
                    $legacy->where('api_pms', $provider)->whereIn('api_id', $externalIds);
                });
            if ($linkIds) {
                $query->orWhereIn('id', $linkIds);
            }
        })->get();
        // Inspect every explicit link on each candidate, including links which
        // did not select this room. Otherwise contradictory A/B mappings would
        // allow both rooms to append their photos to the same core gallery.
        $propertyLinks = Schema::hasTable('pms_property_links')
            ? DB::table('pms_property_links')->whereIn('cms_property_id', $properties->pluck('id'))
                ->get()->groupBy('cms_property_id')
            : collect();

        return $properties->filter(function ($property) use ($room, $provider, $externalIds, $propertyLinks) {
            // Contradictory explicit mappings must be resolved by an admin.
            if (($property->pms_room_id && (int) $property->pms_room_id !== (int) $room->id)
                || ($property->pms_source && $property->pms_source !== $provider)
                || ($property->api_pms && $property->api_pms !== $provider)
                || ($property->api_id !== null && (string) $property->api_id !== ''
                    && !in_array((string) $property->api_id, $externalIds, true))) {
                return false;
            }
            foreach ($propertyLinks->get($property->id, collect()) as $link) {
                if ($link->provider_slug !== $provider
                    || !in_array((string) $link->external_id, $externalIds, true)) {
                    return false;
                }
            }
            return true;
        })->pluck('id')->all();
    }

    public function syncLinkedProperties(PmsRoom $room, bool $dryRun = false): array
    {
        $result = ['properties' => 0, 'added' => 0];
        foreach ($this->linkedPropertyIds($room) as $propertyId) {
            $result['added'] += $this->appendToProperty($room, (int) $propertyId, $dryRun);
            $result['properties']++;
        }
        return $result;
    }

    public function appendToProperty(PmsRoom $room, int $propertyId, bool $dryRun = false): int
    {
        return DB::transaction(function () use ($room, $propertyId, $dryRun) {
            // Serialize with other gallery syncs for this property, including publish.
            if (!DB::table('properties')->where('id', $propertyId)->lockForUpdate()->first()) {
                return 0;
            }
            $existing = DB::table('property_galleries')->where('property_id', $propertyId)->get();
            $urls = [];
            $keys = [];
            foreach ($existing as $image) {
                $urls[$this->url($image->image)] = $image;
                if ($image->source_key) {
                    $keys[$image->source_key] = true;
                }
            }
            $sorting = (int) ($existing->max('sorting') ?? 0);
            $added = 0;
            foreach ($this->sourceImages($room) as $photo) {
                $url = $this->url($photo['url'] ?? '');
                if ($url === '') {
                    continue;
                }
                $key = $this->sourceKey($room, !empty($photo['id']) ? 'id:' . $photo['id'] : 'url:' . $url);
                if (isset($keys[$key])) {
                    continue;
                }
                if (array_key_exists($url, $urls)) {
                    // Adopt a pre-fix copied photo without changing its caption,
                    // status, URL or order. Provenance survives later admin edits.
                    $legacy = $urls[$url];
                    // Upgrade an earlier URL-only cache backfill to a stable
                    // photo ID once a fresh source sync supplies that identity.
                    $canAdopt = $legacy && (!$legacy->source_key
                        || ($legacy->source_pms === $room->pms_source
                            && $legacy->source_key === $this->sourceKey($room, 'url:' . $url)));
                    if (!$dryRun && $canAdopt) {
                        DB::table('property_galleries')->where('id', $legacy->id)->update([
                            'source_pms' => $room->pms_source, 'source_key' => $key,
                        ]);
                        $legacy->source_key = $key;
                    }
                    $keys[$key] = true;
                    continue;
                }
                if (!$dryRun) {
                    DB::table('property_galleries')->insert([
                        'property_id' => $propertyId, 'image' => $url,
                        'caption' => $photo['caption'] ?? '', 'sorting' => ++$sorting,
                        'status' => 'true', 'source_pms' => $room->pms_source, 'source_key' => $key,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $urls[$url] = null;
                $keys[$key] = true;
                $added++;
            }
            return $added;
        });
    }

    private function sourceImages(PmsRoom $room): array
    {
        // New syncs store provider identity with each row, preventing collisions
        // when two providers use the same external room/property IDs.
        $photos = DB::table('pms_images')->where('pms_source', $room->pms_source)
            ->where('pms_property_id', $room->pms_property_id)
            ->where('pms_room_id', $room->pms_room_id)->orderBy('id')->get();
        if ($photos->isNotEmpty()) {
            $images = $photos->map(fn ($photo) => [
                'id' => $photo->source_image_id, 'url' => $photo->url, 'caption' => $photo->text,
            ])->all();
        } else {
            // The room's JSON is already scoped to its provider. Legacy pms_images
            // rows have no reliable provider identity and must not cross-contaminate.
            $urls = json_decode((string) $room->images_json, true);
            $images = is_array($urls) ? array_map(fn ($url) => ['url' => $url], array_filter($urls, 'is_string')) : [];
        }

        if ($room->pms_source === 'hostaway') {
            // Older syncs omitted IDs from pms_images/images_json but retained
            // them in the provider-specific raw cache. Recover those IDs before
            // a later fetch rotates the source URLs; no network request needed.
            $raw = json_decode((string) HostawayData::where('pms_property_id', $room->pms_property_id)
                ->value('raw_units_json'), true);
            if (is_array($raw) && (string) ($raw['id'] ?? '') === (string) $room->pms_property_id) {
                $metadata = [];
                foreach (is_array($raw['listingImages'] ?? null) ? $raw['listingImages'] : [] as $photo) {
                    if (is_array($photo) && is_string($photo['url'] ?? null)) {
                        $metadata[$this->url($photo['url'])] = $photo;
                    }
                }
                foreach ($images as &$image) {
                    $photo = $metadata[$this->url($image['url'] ?? '')] ?? [];
                    $image['id'] = $image['id'] ?? $photo['id'] ?? null;
                    $image['caption'] = $image['caption'] ?? $photo['caption'] ?? $photo['bookingEngineCaption'] ?? '';
                }
                unset($image);
            }
        }
        return $images;
    }

    private function url(mixed $url): string
    {
        $url = is_string($url) ? trim($url) : '';
        return str_starts_with($url, '//') ? 'https:' . $url : $url;
    }

    private function sourceKey(PmsRoom $room, string $identity): string
    {
        return hash('sha256', json_encode([
            (string) $room->pms_source, (string) $room->pms_property_id,
            (string) $room->pms_room_id, $identity,
        ]));
    }
}
