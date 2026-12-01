<?php

namespace App\Services;

use App\Models\{BasicSetting, Cms, Faq, Property, Testimonial};
use Illuminate\Support\Collection;

/** Request-local readers for records edited in their dedicated admin modules. */
class WebsiteData
{
    private ?array $settings = null;
    private ?Collection $properties = null;
    private ?Collection $reviews = null;
    private ?Collection $pages = null;
    private ?array $copyDefinitions = null;

    public function settings(): array
    {
        return $this->settings ??= BasicSetting::pluck('value', 'name')->all();
    }

    public function setting(string $key, string $fallback = ''): string
    {
        $settings = $this->settings();
        return array_key_exists($key, $settings) ? (string) ($settings[$key] ?? '') : $fallback;
    }

    public function settingUrl(string $key, string $fallback): string
    {
        $value = trim($this->setting($key));
        if ($value === '' || preg_match('/[\x00-\x20<>"\'\\\\]/', $value) || str_starts_with($value, '//')) return $fallback;
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) return preg_match('~^https?://~i', $value) ? $value : $fallback;
        return str_starts_with($value, '#') ? $value : url('/'.ltrim($value, '/'));
    }

    public function copyDefinitions(): array
    {
        return $this->copyDefinitions ??= json_decode(file_get_contents(resource_path('views/front/content-shared/ui.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function copy(string $key, array $values = []): string
    {
        $default = $this->copyDefinitions()[$key]['default'] ?? '';
        $value = $this->setting($key, $default);
        foreach ($values + ['brand'=>$this->setting('website', 'La Vida Belize')] as $token=>$replacement) $value = str_replace('{'.$token.'}', (string) $replacement, $value);
        return $value;
    }

    public function reviewScoreLabel(object $review): string { return $this->copy('review_score_label', ['score'=>$this->reviewScore($review)]); }

    public function reviewScore(object $review): ?float
    {
        $score = $review->score ?? $review->rating;
        if (!is_numeric($score)) return null;
        $score = (float) $score;
        // Older imports stored score out of ten; the native editor uses five.
        if ($score > 5 && $score <= 10) $score /= 2;
        return max(0, min(5, $score));
    }

    public function reviewStars(object $review): string
    {
        $score = $this->reviewScore($review);
        if ($score === null) return '';
        $filled = (int) floor($score);
        return str_repeat('★', $filled).str_repeat('☆', 5-$filled).($score != floor($score) ? ' ('.$score.'/5)' : '');
    }

    public function media(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') return '';
        return preg_match('~^https?://~i', $path) ? $path : asset(ltrim($path, '/'));
    }

    public function properties(bool $home = false): Collection
    {
        $rows = $this->properties ??= Property::with(['galleryImages' => function ($query) {
            $query->where('status', 'true')->orderBy('sorting')->orderBy('id');
        }])->where('status', 'true')->orderBy('ordering')->orderBy('id')->get();
        return $home ? $rows->filter(fn ($p) => in_array((string) $p->is_home, ['true', '1'], true))->values() : $rows;
    }

    public function propertyKey(Property $property): string { return 'property-'.$property->id; }

    public function propertyUrl(Property $property): string { return url('/stay/'.$property->seo_url); }

    public function reviews(bool $home = false): Collection
    {
        $rows = $this->reviews ??= Testimonial::where('status', 'true')->orderBy('id')->get();
        return $home ? $rows->filter(fn ($r) => in_array((string) $r->is_home, ['true', '1'], true))->sortBy(fn ($r) => [(int) ($r->home_order ?? 9999), $r->id])->values() : $rows;
    }

    public function reviewMeta(Testimonial $review): string
    {
        if (trim((string) $review->profile) !== '') return (string) $review->profile;
        $property = $this->properties()->firstWhere('id', (int) $review->property_id);
        $date = (string) $review->stay_date;
        try { $date = $date !== '' ? \Carbon\Carbon::parse($date)->format('F Y') : ''; } catch (\Throwable $e) {}
        return implode(' · ', array_filter([$property?->name ?? $this->setting('website', 'La Vida Belize'), $date]));
    }

    public function faqs(): Collection
    {
        return Faq::where(function ($query) { $query->whereNull('property_id')->orWhere('property_id', 0); })->orderBy('id')->get();
    }

    public function visibleLink(string $url): bool
    {
        if (preg_match('~^(?:https?://|mailto:|tel:|#)~i', $url)) {
            if (!str_starts_with($url, url('/'))) return true;
        }
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $aliases = ['faqs' => 'faq', 'experiences' => 'experience', 'our-story' => 'about-us', 'contact-us'=>'contact', 'explore'=>'attractions', 'privacy-policy'=>'privacy', 'terms-of-service'=>'terms', 'booking-confirmed-instant'=>'booking-confirmed'];
        $path = $aliases[$path] ?? $path;
        if (str_starts_with($path, 'attractions/')) $path = 'attractions-'.substr($path, strlen('attractions/'));
        if (str_starts_with($path, 'attractions')) $feature = 'front_attractions';
        else $feature = \App\Helper\FeatureFlags::frontPageFeature($path);
        $flags = json_decode($this->setting('feature_flags', '{}'), true) ?: [];
        if ($feature && array_key_exists($feature, $flags) && !$flags[$feature]) return false;
        $pages = $this->pages ??= Cms::get(['seo_url', 'templete', 'publish']);
        $page = $pages->firstWhere('seo_url', $path === '' ? 'home' : $path);
        return !$page || $page->publish === 'published';
    }

    public function links(string $key, array $fallback): array
    {
        $raw = $this->settings()[$key] ?? null;
        $rows = $raw === null || $raw === '' ? $fallback : (json_decode((string) $raw, true) ?: []);
        $links = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            if (($row['type'] ?? '') === 'dropdown') {
                $children = $this->filterLinks($row['children'] ?? []);
                if ($key === 'nav_menu' && $children) $links[] = ['label'=>(string) ($row['label'] ?? ''), 'children'=>$children];
                else foreach ($children as $child) $links[] = $child;
            } elseif (($row['type'] ?? '') === 'property') {
                if ($property = $this->properties()->first()) $links[] = ['label' => $row['label'] ?? $property->name, 'url' => $this->propertyUrl($property)];
            } else { foreach ($this->filterLinks([$row]) as $link) $links[] = $link; }
        }
        return $links;
    }

    private function filterLinks(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $url = trim((string) ($row['url'] ?? ''));
            if ($url === '' || preg_match('~^(?:javascript|data|vbscript):~i', $url) || !$this->visibleLink($url)) continue;
            if (!preg_match('~^(?:https?://|mailto:|tel:|#)~i', $url)) $url = url('/'.ltrim($url, '/'));
            $out[] = ['label' => (string) ($row['label'] ?? ''), 'url' => $url];
        }
        return $out;
    }

    public function payload(): array
    {
        $result = ['listings' => ['all' => url('/properties')], 'capacity' => [], 'gallery' => [], 'reviews' => [], 'email' => $this->setting('email', 'info@lavidabelize.com')];
        $result['brand'] = $this->setting('website', 'La Vida Belize');
        $result['copy'] = [];
        foreach ($this->copyDefinitions() as $key=>$definition) $result['copy'][$key] = $this->setting($key,$definition['default']);
        $result['ui'] = ['checkinPrompt'=>$this->setting('booking_checkin_prompt', 'Choose your check-in date'), 'checkoutPrompt'=>$this->setting('booking_checkout_prompt', 'Choose your check-out date'), 'guestSingular'=>$this->setting('booking_guest_singular', 'guest'), 'guestPlural'=>$this->setting('booking_guest_plural', 'guests')];
        foreach ($this->properties() as $property) {
            $key = $this->propertyKey($property);
            $result['listings'][$key] = $this->propertyUrl($property);
            $result['capacity'][$key] = (int) $property->sleeps;
            $photos = $property->galleryImages->map(fn ($g) => $this->media($g->image))->filter()->values()->all();
            if ($property->feature_image) array_unshift($photos, $this->media($property->feature_image));
            $photos = array_values(array_unique($photos));
            $result['gallery'][$key] = ['name' => $property->card_heading ?: $property->name, 'pill' => $property->card_subtitle ?: $property->subtitle, 'desc' => strip_tags((string) ($property->card_description ?: $property->short_description)), 'photos' => $photos];
        }
        foreach ($this->reviews(true) as $review) $result['reviews'][] = ['quote' => strip_tags((string) ($review->home_excerpt ?: $review->message)), 'name' => $review->name, 'meta' => $review->home_meta ?: $this->reviewMeta($review), 'image'=>$this->media($review->image), 'score'=>$this->reviewScore($review)];
        return $result;
    }
}
