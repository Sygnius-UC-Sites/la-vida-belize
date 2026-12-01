<?php

namespace App\Services\Media;

use App\Helper\FeatureFlags;
use App\Models\Cms;
use App\Models\MediaAsset;
use App\Services\SiteContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Request-local semantic assignments. This is deliberately not the deletion guard. */
class MediaPlacementIndex
{
    private bool $built = false;
    private array $placements = [];
    private array $branding = [];
    private array $schemaDefaults = [];
    private array $contexts = ['new' => 'This page', 'assets' => 'This page'];
    private array $contextPaths = [];
    private array $labels = ['all' => 'All website images', 'current' => 'Current website', 'unused' => 'Unassigned images', 'home' => 'Home', 'attractions' => 'Attractions', 'pages' => 'Other pages', 'assets' => 'Website assets'];

    public function __construct(private MediaPath $paths, private SiteContent $content) {}

    public function isBranding(MediaAsset $asset): bool
    {
        $this->build();
        $path = $this->paths->normalize($asset->path);
        // Native branding uploads have always used logo-<unique id> names.
        // Restrict stock-name detection to exact stems, never a photo substring.
        $stem = strtolower(pathinfo((string) $path, PATHINFO_FILENAME));
        if (in_array($asset->source, ['branding', 'branding-upload'], true) || isset($this->branding[$path ?? ''])
            || $path === 'front/emailer/images/footer.png') return true;
        if (in_array($stem, ['logo', 'favicon', 'themelogo', 'header-logo', 'footer-logo', 'header_logo', 'footer_logo', 'logo-white', 'logo-dark', 'logo-light'], true)) return true;
        // The historical generic settings uploader also prefixed owner/banner
        // photos with logo-. A known photo assignment takes precedence over
        // that ambiguous filename convention.
        $photoPlacements = array_filter($this->placements($asset), fn ($placement) => !in_array($placement['owner_label'], ['Website design', 'Branding'], true));
        return preg_match('/^logo-[a-f0-9-]{10,}$/i', $stem) === 1 && $photoPlacements === [];
    }

    public function categories(MediaAsset $asset): array
    {
        $placements = $this->placements($asset);
        $ids = array_values(array_unique(array_column($placements, 'category_id')));
        return array_map(fn ($id) => ['id' => $id, 'label' => $this->labels[$id]], $ids);
    }

    public function placements(MediaAsset $asset): array
    {
        $this->build();
        return array_values($this->placements[$this->paths->normalize($asset->path) ?? ''] ?? []);
    }

    public function contextLabel(string $context): ?string
    {
        $this->build();
        return $this->contexts[$context] ?? null;
    }

    public function matches(MediaAsset $asset, string $category, ?string $context = null): bool
    {
        $placements = $this->placements($asset);
        return match ($category) {
            'page' => $context !== null && isset($this->contextPaths[$context][$this->paths->normalize($asset->path) ?? '']),
            'all' => true,
            'current' => $placements !== [],
            'unused' => $placements === [],
            default => in_array($category, array_column($placements, 'category_id'), true),
        };
    }

    public function facets(iterable $assets, ?string $context = null): array
    {
        $this->build();
        $labels = $context !== null && isset($this->contexts[$context]) ? ['page' => $this->contexts[$context]] + $this->labels : $this->labels;
        $counts = array_fill_keys(array_keys($labels), 0);
        foreach ($assets as $asset) {
            foreach ($counts as $id => &$count) {
                if ($this->matches($asset, $id, $context)) $count++;
            }
            unset($count);
        }
        return array_map(fn ($id) => ['id' => $id, 'label' => $labels[$id], 'count' => $counts[$id]], array_keys($labels));
    }

    public function present(MediaAsset $asset, MediaLibrary $library): array
    {
        try {
            $this->paths->resolve($asset->path);
            $health = ['available' => true];
        } catch (\InvalidArgumentException $e) {
            $health = ['available' => false, 'message' => 'The original image is unavailable. Choose a replacement in its editor.'];
        }
        return $library->present($asset) + ['categories' => $this->categories($asset), 'placements' => $this->placements($asset), 'health' => $health];
    }

    private function add(mixed $value, string $category, string $owner, string $field, ?string $editor = null, ?string $target = null, ?string $section = null, ?string $note = null, ?string $context = null): void
    {
        foreach ($this->extract($value) as $path) {
            // Exact editor membership is separate from broad website categories.
            // It remains available even when a placement's edit link is hidden.
            if ($context !== null) $this->contextPaths[$context][$path] = true;
            if ($category === 'assets' || str_starts_with($category, 'property-')) $this->contextPaths[$category][$path] = true;
            $url = null;
            if ($editor && !FeatureFlags::urlHidden($editor)
                && (!$section || FeatureFlags::enabled($section) || FeatureFlags::isDeveloper())) {
                $url = url($editor).($target ? '?'.http_build_query(['media_field' => $target]) : '');
            }
            $placement = ['category_id' => $category, 'owner_label' => $owner, 'field_label' => $field,
                'label' => $owner.' · '.$field, 'edit_url' => $url];
            if ($note) $placement['note'] = $note;
            $this->placements[$path][hash('sha256', json_encode($placement))] = $placement;
        }
    }

    /** Parse each field/source once, then look assets up by canonical path. */
    private function extract(mixed $value): array
    {
        if (is_array($value)) {
            $paths = [];
            foreach ($value as $entry) $paths = array_merge($paths, $this->extract($entry));
            return array_values(array_unique($paths));
        }
        if (!is_string($value) || $value === '') return [];
        $json = json_decode($value, true);
        if (is_array($json) || (is_string($json) && $json !== $value)) return $this->extract($json);
        $value = html_entity_decode(str_replace('\\/', '/', $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $roots = implode('|', array_map(fn ($root) => preg_quote(trim($root, '/'), '~'), config('media-library.roots')));
        preg_match_all('~(?:https?:)?//[^\s<>"\'()]+|(?<![a-zA-Z0-9_/-])/?(?:site/)?(?:'.$roots.')/[^\s<>"\'()]+~i', $value, $matches);
        preg_match_all('~(["\'])([^"\']+)\1~s', $value, $quoted);
        $paths = [];
        foreach (array_merge([$value], $matches[0], $quoted[2]) as $candidate) {
            foreach (array_unique(array_merge([$candidate], explode(',', $candidate))) as $source) {
                $path = $this->paths->normalize(preg_replace('/\s+\d+(?:\.\d+)?[wx]\s*$/i', '', trim($source)));
                if ($path && preg_match('/\.(?:jpe?g|png|webp|gif|svg|avif|ico)$/i', $path)) $paths[$path] = true;
            }
        }
        return array_keys($paths);
    }

    private function rows(string $table): array
    {
        return Schema::hasTable($table) ? DB::table($table)->get()->keyBy('id')->all() : [];
    }

    private function build(): void
    {
        if ($this->built) return;
        $this->built = true;
        $settings = DB::table('basic_settings')->pluck('value', 'name')->all();
        $headerLogo = ($settings['header_logo'] ?? '') ?: 'assets/logo.png';
        foreach (['header_logo' => 'Header logo', 'footer_logo' => 'Footer logo', 'favicon' => 'Browser icon', 'footer-image' => 'Legacy footer logo'] as $key => $label) {
            $value = match ($key) {
                'header_logo' => $headerLogo,
                'footer_logo' => ($settings[$key] ?? '') ?: $headerLogo,
                'favicon' => $settings[$key] ?? 'assets/favicon.svg',
                default => $settings[$key] ?? '',
            };
            foreach ($this->extract($value) as $path) $this->branding[$path] = true;
            $legacy = $key === 'footer-image';
            $this->add($value, 'assets', 'Branding', $label, $legacy ? null : 'admin/setting', $key, 'settings_tab_branding',
                $legacy ? 'Saved legacy footer logo; this control is not present in the current settings editor.' : null);
        }
        foreach (['owner_image', 'default_header_image'] as $key) {
            $this->add($settings[$key] ?? '', 'assets', 'Website settings', Str::headline($key), null, null, null,
                'Saved legacy settings image; this control is not present in the current settings editor.');
        }

        foreach (Cms::all() as $page) {
            $context = 'cms-'.$page->id;
            $this->contexts[$context] = 'This page';
            $category = $page->templete === 'home' ? 'home' : (str_starts_with((string) $page->templete, 'attraction') ? 'attractions' : 'pages');
            $owner = $page->name ?: Str::headline($page->templete ?: $page->seo_url);
            $fields = $this->content->fields($page);
            foreach ($fields as $key => $field) {
                if (($field['type'] ?? '') !== 'image') continue;
                foreach ($this->extract($field['default'] ?? '') as $path) $this->schemaDefaults[$path] = true;
                $this->add($this->content->value($page, $key), $category, $owner, $field['label'] ?? Str::headline($key), 'admin/cms/'.$page->id.'/edit', 'content-'.$key,
                    null, $page->publish === 'published' ? null : 'This page is not published.', $context);
            }
            // Old CMS templates retain their dedicated image controls. Schema
            // pages use only effective fields, never stale legacy/default values.
            if (!$fields) foreach ($page->getAttributes() as $key => $value) {
                if (preg_match('/image|background|description/i', $key)) $this->add($value, $category, $owner, Str::headline($key), 'admin/cms/'.$page->id.'/edit', $key, null, null, $context);
            }
        }

        $properties = $this->rows('properties');
        $galleries = $this->rows('property_galleries');
        foreach ($properties as $property) {
            $category = 'property-'.$property->id;
            $this->labels[$category] = $property->name;
            $this->contexts[$category] = $property->name;
            foreach (['feature_image' => 'Cover image', 'banner_image' => 'Banner image'] as $key => $label) {
                $this->add($property->$key ?? '', $category, $property->name, $label, 'admin/properties/'.$property->id.'/edit', $key);
            }
            if ((string) $property->status === 'true' && in_array((string) $property->is_home, ['true', '1'], true)) {
                $firstPhoto = collect($galleries)->filter(fn ($photo) => (int) $photo->property_id === (int) $property->id && (string) $photo->status === 'true')
                    ->sortBy(fn ($photo) => [(int) $photo->sorting, (int) $photo->id])->first();
                $this->add($property->feature_image ?: ($firstPhoto->image ?? ''), 'home', $property->name, 'Featured property card',
                    'admin/properties/'.$property->id.'/edit', $property->feature_image ? 'feature_image' : 'photos',
                    $property->feature_image ? null : 'prop_section_photos', 'This cover also feeds the property listing and detail page.');
            }
        }
        $groups = $this->rows('property_amenity_groups');
        foreach (['property_galleries', 'property_spaces', 'property_amenity_groups', 'property_amenities'] as $table) {
            $rows = match ($table) { 'property_amenity_groups' => $groups, 'property_galleries' => $galleries, default => $this->rows($table) };
            foreach ($rows as $row) {
                $group = $table === 'property_amenities' ? ($groups[$row->property_amenity_id] ?? null) : null;
                $property = $properties[$row->property_id ?? $group?->property_id ?? 0] ?? null;
                if (!$property) continue;
                $gallery = $table === 'property_galleries';
                $space = $table === 'property_spaces';
                $target = $gallery ? 'photos' : ($space ? 'space_image' : 'image');
                $label = $gallery ? 'Gallery photo'.(!empty($row->caption) ? ' — '.$row->caption : '') : ($space ? 'Space — '.$row->space_name : 'Amenity — '.$row->name);
                $editor = $space ? null : 'admin/properties/'.$property->id.'/edit';
                if ($table === 'property_amenity_groups') $editor = 'admin/properties/'.$property->id.'/group-amenities/'.$row->id.'/edit';
                if ($group) $editor = 'admin/properties/'.$property->id.'/group-amenities/'.$group->id.'/amenities/'.$row->id.'/edit';
                $this->add($row->image ?? $row->space_image ?? '', 'property-'.$property->id, $property->name, $label, $editor, $target, $gallery ? 'prop_section_photos' : 'prop_section_amenities',
                    $space ? 'Saved legacy space image; this control is not present in the current property editor.' : null);
            }
        }
        $rooms = $this->rows('property_rooms');
        $items = $this->rows('property_room_items');
        foreach ($this->rows('property_room_item_images') as $row) {
            $item = $items[$row->sub_room_id] ?? null;
            $room = $rooms[$item?->room_id ?? 0] ?? null;
            $property = $properties[$room?->property_id ?? 0] ?? null;
            if ($property) $this->add($row->sub_room_image, 'property-'.$property->id, $property->name, 'Room — '.$item->sub_room_title, null, null, null,
                'Saved legacy room image; this control is not present in the current room editor.');
        }
        foreach (['attractions' => ['attractions', 'admin/attractions'], 'attraction_categories' => ['attractions', 'admin/attraction-categories'],
            'testimonials' => ['pages', 'admin/testimonials'], 'locations' => ['pages', 'admin/locations'], 'our_teams' => ['pages', 'admin/our-teams'],
            'pms_properties' => ['pages', 'admin/pms_properties'], 'pms_rooms' => ['pages', 'admin/pms_rooms'],
            'blogs' => ['pages', null], 'blog_categories' => ['pages', null], 'galleries' => ['assets', null], 'sliders' => ['home', null],
            'services' => ['pages', null], 'our_clients' => ['pages', null], 'direct_booking_benefits' => ['pages', null]] as $table => [$category, $editor]) {
            foreach ($this->rows($table) as $row) {
                $contextType = match ($table) { 'attractions' => 'attraction', 'attraction_categories' => 'attraction-category', 'testimonials' => 'testimonial', 'locations' => 'location', 'our_teams' => 'our-team', 'pms_properties' => 'pms-property', 'pms_rooms' => 'pms-room', default => null };
                $context = $contextType ? $contextType.'-'.$row->id : null;
                if ($context) $this->contexts[$context] = 'This page';
                foreach ((array) $row as $key => $value) {
                    if (!preg_match('/^(?:image(?:_\d+)?|banner_?image|feature_image|attraction_image|photo|icon)$/i', $key)) continue;
                    $controls = match ($table) {
                        'attractions', 'attraction_categories' => ['image', 'bannerImage'],
                        'testimonials', 'our_teams' => ['image'], 'locations' => ['image', 'attraction_image', 'bannerImage'],
                        'pms_properties', 'pms_rooms' => ['banner_image'],
                        default => [],
                    };
                    $this->add($value, $category, (string) ($row->name ?? $row->title ?? Str::headline($table)), Str::headline($key),
                        $editor && in_array($key, $controls, true) ? $editor.'/'.$row->id.'/edit' : null, $key, null, null, $context);
                }
            }
        }

        // Shared active layout assets only. CMS defaults are read through their
        // schema above, so an overridden image does not remain falsely assigned.
        foreach (array_merge([resource_path('views/front/layouts/brad.blade.php')],
            glob(resource_path('views/front/partials/*.blade.php')) ?: [], [public_path('css/styles.css')]) as $file) {
            if (!is_file($file)) continue;
            $text = file_get_contents($file);
            foreach ($this->extract($text) as $path) {
                if (isset($this->placements[$path]) || isset($this->schemaDefaults[$path])) continue;
                $this->add($path, 'assets', 'Website design', 'Shared website image', null, null, null, 'Used by the website layout.');
            }
        }
    }
}
