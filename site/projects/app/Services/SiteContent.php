<?php

namespace App\Services;

use App\Models\Cms;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Current-design fields, shared by their native admin controls and Blade readers. */
class SiteContent
{
    private array $schemas = [];

    public function fields(?object $page): array
    {
        $template = (string) ($page->templete ?? '');
        if (!preg_match('/^[a-z0-9-]+$/', $template)) return [];
        if (!array_key_exists($template, $this->schemas)) {
            $file = resource_path('views/front/content/' . $template . '.json');
            $this->schemas[$template] = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
        }
        return $this->schemas[$template];
    }

    public function supports(?object $page): bool { return $page instanceof Cms && $this->fields($page) !== []; }

    public function isSystemPage(?object $page): bool
    {
        return $page instanceof Cms && in_array($page->templete, ['checkout','payment-success','payment-failed','magic-link-payment','magic-link-expired','booking-confirmed','booking-request-received','booking'], true);
    }

    public function systemLabels(?object $page): array
    {
        if (!$this->isSystemPage($page)) return [];
        $file = resource_path('views/front/content-system/'.$page->templete.'.json');
        return is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function systemLink(?object $page, string $key, string $fallback = ''): string
    {
        $definition = $this->systemLabels($page)[$key] ?? [];
        $value = (string) \Helper::label($page,$key,$definition['default'] ?? $fallback);
        if ($value === '' && !empty($definition['inherit'])) $value = $fallback;
        $value = $this->safeUrl($value);
        return $value !== '' && !preg_match('~^(?:https?://|mailto:|tel:|#)~i',$value) ? url('/'.ltrim($value,'/')) : $value;
    }

    public function systemCopy(?object $page): array
    {
        $values = [];
        foreach ($this->systemLabels($page) as $key=>$field) $values[$key] = (string) \Helper::label($page,$key,$field['default']);
        return $values;
    }

    public function value(?object $page, string $key, $fallback = ''): string
    {
        $fields = $this->fields($page);
        $field = $fields[$key] ?? [];
        $values = $page->brad_content ?? [];
        if (is_string($values)) $values = json_decode($values, true) ?: [];
        if (is_array($values) && array_key_exists($key, $values)) return (string) ($values[$key] ?? '');
        $alias = $field['alias'] ?? null;
        if ($alias && isset($page->$alias)) return (string) $page->$alias;
        return (string) ($field['default'] ?? $fallback);
    }

    public function text(?object $page, string $key, $fallback = ''): string { return $this->value($page, $key, $fallback); }

    public function html(?object $page, string $key, $fallback = ''): string
    {
        return $this->format($this->value($page, $key, $fallback));
    }

    public function link(?object $page, string $key, $fallback = ''): string
    {
        $value = $this->safeUrl($this->value($page, $key, $fallback));
        return str_starts_with($value, '/') && !str_starts_with($value, '//') ? url($value) : $value;
    }

    public function image(?object $page, string $key, $fallback = ''): string
    {
        $value = $this->safeUrl($this->value($page, $key, $fallback), true);
        if ($value === '') return 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=';
        return preg_match('~^https?://~i', $value) ? $value : asset(ltrim($value, '/'));
    }

    public function prepare(Request $request, ?Cms $page): array
    {
        $probe = $page ?? new Cms(['templete' => $request->input('templete')]);
        $fields = $this->fields($probe);
        if (!$fields) {
            if (!$this->isSystemPage($probe)) return [];
            $systemValues = [];
            if ($request->exists('description') && in_array($probe->templete, ['payment-success','payment-failed','magic-link-expired','booking-confirmed','booking-request-received'], true)) {
                $rawDescription = $request->input('description');
                if (!is_scalar($rawDescription) && $rawDescription !== null) throw ValidationException::withMessages(['description'=>'Enter a text value.']);
                $systemValues['description'] = strip_tags((string) ($rawDescription ?? ''));
            }
            if (!$request->exists('system_labels')) return $systemValues;
            $submitted = $request->input('system_labels');
            if (!is_array($submitted)) throw ValidationException::withMessages(['system_labels'=>'Use the page label fields.']);
            $raw = $page?->ui_labels;
            $decoded = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            $values = [];
            foreach ($decoded as $key=>$value) {
                if (is_array($value) && isset($value['key'])) $values[$value['key']] = (string) ($value['value'] ?? '');
                elseif (is_string($key)) $values[$key] = (string) ($value ?? '');
            }
            foreach ($this->systemLabels($probe) as $key=>$definition) {
                if (!array_key_exists($key,$submitted)) continue;
                if (!is_scalar($submitted[$key]) && $submitted[$key] !== null) throw ValidationException::withMessages(['system_labels.'.$key=>'Enter a text value.']);
                $value = (string) ($submitted[$key] ?? '');
                if (mb_strlen($value)>20000) throw ValidationException::withMessages(['system_labels.'.$key=>'Keep this field under 20,000 characters.']);
                if ($definition['type'] === 'url') {
                    $clean = $this->safeUrl($value);
                    if (trim($value) !== '' && $clean === '') throw ValidationException::withMessages(['system_labels.'.$key=>'Enter a website path or a supported link.']);
                    $values[$key] = $clean;
                } else $values[$key] = $definition['type'] === 'html' ? $this->format($value) : strip_tags($value);
            }
            return $systemValues + ['ui_labels'=>json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        }
        $submitted = $request->input('brad_content', []);
        if (!is_array($submitted)) throw ValidationException::withMessages(['brad_content' => 'Please use the page content fields.']);
        $values = $page?->brad_content ?? [];
        if (is_string($values)) $values = json_decode($values, true) ?: [];
        $values = is_array($values) ? $values : [];
        $result = [];
        foreach ($fields as $key => $field) {
            $alias = $field['alias'] ?? null;
            if ($alias && $request->exists($alias) && !$request->hasFile($alias)) {
                $raw = $request->input($alias);
            } elseif (array_key_exists($key, $submitted)) {
                $raw = $submitted[$key];
            } else { continue; }
            if (!is_scalar($raw) && $raw !== null) throw ValidationException::withMessages(['brad_content.' . $key => 'Enter a text value.']);
            $value = (string) ($raw ?? '');
            if (mb_strlen($value) > 20000) throw ValidationException::withMessages(['brad_content.' . $key => 'Keep this field under 20,000 characters.']);
            $type = $field['type'] ?? 'text';
            if (in_array($type, ['image', 'url', 'video'], true)) {
                $clean = $this->safeUrl($value, $type === 'image');
                if (trim($value) !== '' && $clean === '') throw ValidationException::withMessages(['brad_content.' . $key => 'Enter a website path or a supported http, https, mailto, or tel link.']);
                $value = $clean;
            } elseif ($type === 'html') { $value = $this->format($value); }
            $values[$key] = $value;
            if ($alias) $result[$alias] = $value;
        }
        $result['brad_content'] = $values;
        return $result;
    }

    private function safeUrl(string $value, bool $image = false): string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($value === '') return '';
        if (preg_match('/[\x00-\x20<>"\'\\\\]/', $value)) return '';
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) {
            return preg_match($image ? '~^https?://~i' : '~^(?:https?://|mailto:|tel:)~i', $value) ? $value : '';
        }
        if (str_starts_with($value, '//') || str_contains(rawurldecode($value), '..')) return '';
        return $value;
    }

    private function format(string $value): string
    {
        // Preserve the design's one supported emphasis class, never arbitrary attributes.
        $value = strip_tags($value, '<br><i><em><strong><b><span>');
        return preg_replace_callback('~<(br|i|em|strong|b|span)\b([^>]*)>~i', function ($match) {
            $tag = strtolower($match[1]);
            return $tag === 'span' && preg_match('~\bclass\s*=\s*([\"\'])italic\1~i', $match[2])
                ? '<span class="italic">' : '<'.$tag.'>';
        }, $value);
    }
}
