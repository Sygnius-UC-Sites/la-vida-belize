<?php

namespace App\Services;

use App\Models\Property;
use App\Models\Pms\PmsRoom;

/** Resolve explicit CMS/PMS identities without guessing from names or slugs. */
class PmsCalendarLink
{
    public function isLinked(Property $property): bool
    {
        return (bool) ($property->pms_room_id || $property->pms_source || $property->api_pms);
    }

    public function resolve(Property $property): ?PmsRoom
    {
        $source = (string) ($property->pms_source ?: $property->api_pms);
        if ($property->pms_source && $property->api_pms && $property->pms_source !== $property->api_pms) {
            return null;
        }
        if ($property->pms_room_id) {
            // The CMS column is a local primary key, never a provider room ID.
            $room = PmsRoom::find($property->pms_room_id);
            if (!$room || !$room->pms_source || ($source !== '' && $room->pms_source !== $source)) {
                return null;
            }
            if ($property->api_id && (string) $property->api_id !== (string) $room->pms_room_id
                && (string) $property->api_id !== (string) $room->pms_property_id) {
                return null;
            }
            return $room;
        }
        if ($source === '' || !$property->api_id) {
            return null;
        }
        $rooms = PmsRoom::where('pms_source', $source)
            ->where('pms_room_id', (string) $property->api_id)->limit(2)->get();
        return $rooms->count() === 1 ? $rooms->first() : null;
    }
}
