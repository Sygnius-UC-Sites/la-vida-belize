<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveCallbackFilterIterator;
use RecursiveIteratorIterator;
use Throwable;

class MediaUsageResolver
{
    public function __construct(private MediaPath $paths) {}

    public function inspect(MediaAsset|string $asset): array
    {
        $path = $this->paths->normalize($asset instanceof MediaAsset ? $asset->path : $asset);
        $usages = [];
        $errors = [];
        if ($path === null) {
            return ['complete' => false, 'used' => false, 'usages' => [], 'errors' => ['Invalid media path.']];
        }

        try {
            $tables = Schema::getTableListing(null, false);
            foreach (config('media-library.required_tables') as $required) {
                if (!in_array($required, $tables, true)) {
                    $errors[] = 'Missing content table: '.$required;
                }
            }
            foreach ($tables as $table) {
                if (in_array($table, config('media-library.ignored_tables'), true)) {
                    continue;
                }
                if (!in_array($table, config('media-library.content_tables'), true)) {
                    $errors[] = 'Unclassified reference table: '.$table;
                    continue;
                }
                $columns = Schema::getColumns($table);
                $textColumns = array_column(array_filter($columns, fn ($column) => preg_match('/char|text|json|enum|clob/i', $column['type_name'])), 'name');
                $hasId = in_array('id', array_column($columns, 'name'), true);
                if (!$textColumns) {
                    continue;
                }
                $query = DB::table($table)->select(array_unique(array_merge($hasId ? ['id'] : [], $textColumns)));
                // Never filter by publication/status: drafts and disabled gallery
                // rows must also retain their original images.
                foreach ($query->cursor() as $row) {
                    foreach ($textColumns as $column) {
                        if ($this->references((string) ($row->$column ?? ''), $path)) {
                            $usages[] = ['type' => 'database', 'table' => $table, 'id' => $hasId ? $row->id : null, 'field' => $column];
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $errors[] = 'The database reference scan could not complete.';
        }

        foreach (config('media-library.reference_roots') as $root) {
            try {
                if (!is_dir($root) || !is_readable($root)) {
                    $errors[] = 'A website source directory is unavailable.';
                    continue;
                }
                $sources = new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS), fn ($file) => !$file->isDir() || !in_array($file->getFilename(), ['vendor', 'node_modules', '.git'], true));
                foreach (new RecursiveIteratorIterator($sources) as $file) {
                    if (!$file->isFile() || !in_array(strtolower($file->getExtension()), ['php', 'html', 'css', 'js', 'json', 'svg'], true)) {
                        continue;
                    }
                    $content = file_get_contents($file->getPathname());
                    if ($content === false) {
                        $errors[] = 'A website source file could not be read.';
                        continue;
                    }
                    if ($this->references($content, $path, $file->getPathname())) {
                        $name = str_replace('\\', '/', $file->getPathname());
                        $prefix = str_replace('\\', '/', base_path()).'/';
                        $publicPrefix = str_replace('\\', '/', public_path()).'/';
                        $name = str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : str_replace($publicPrefix, '', $name);
                        $usages[] = ['type' => 'template', 'file' => $name];
                    }
                }
            } catch (Throwable $e) {
                report($e);
                $errors[] = 'The website source scan could not complete.';
            }
        }

        return ['complete' => $errors === [], 'used' => $usages !== [], 'usages' => $usages, 'errors' => array_values(array_unique($errors))];
    }

    public function references(string $text, string $path, ?string $sourceFile = null): bool
    {
        // Decode JSON first so escaped slashes/Unicode and nested rich content
        // use precisely the same path rules as ordinary columns.
        $json = json_decode($text, true);
        if (is_array($json)) {
            foreach ($json as $key => $value) {
                if ((is_string($key) && $this->references($key, $path, $sourceFile))
                    || (is_string($value) && $this->references($value, $path, $sourceFile))
                    || (is_array($value) && $this->references(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $path, $sourceFile))) {
                    return true;
                }
            }
            return false;
        }
        if (is_string($json) && $json !== $text) {
            return $this->references($json, $path, $sourceFile);
        }
        $text = html_entity_decode(str_replace(['\\/', '\\'], '/', $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($this->candidateReferences($text, $path, $sourceFile)) {
            return true;
        }
        // Quoted HTML attributes, asset() arguments and CSS URLs may contain
        // literal spaces in legacy filenames. Keep those values intact.
        preg_match_all('~(["\'])([^"\']+)\1~s', $text, $quoted);
        foreach ($quoted[2] as $candidate) {
            if ($this->candidateReferences($candidate, $path, $sourceFile)) {
                return true;
            }
            foreach (explode(',', $candidate) as $source) {
                $source = preg_replace('/\s+\d+(?:\.\d+)?[wx]\s*$/i', '', trim($source));
                if ($this->candidateReferences($source, $path, $sourceFile)) {
                    return true;
                }
            }
        }
        // Match whole image paths, never basename substrings (a.jpg must not
        // protect other-a.jpg or a.jpg.bak). URL host differences intentionally
        // protect locally mirrored assets after moving a website/domain.
        $roots = config('media-library.roots');
        usort($roots, fn ($a, $b) => strlen($b) <=> strlen($a));
        $rootPattern = implode('|', array_map(fn ($root) => preg_quote(trim($root, '/'), '~'), $roots));
        preg_match_all('~(?:(?:https?:)?//[^\s<>"\'()]+|(?<![a-zA-Z0-9_/-])/?(?:site/)?(?:'.$rootPattern.')/[^\s<>"\'()]+)~i', $text, $matches);
        foreach ($matches[0] as $candidate) {
            $candidate = rtrim($candidate, ',;]}');
            if ($this->candidateReferences($candidate, $path, $sourceFile)) {
                return true;
            }
            // srcset allows adjacent comma-separated candidates, with or
            // without density/width descriptors or surrounding whitespace.
            foreach (explode(',', $candidate) as $source) {
                if ($this->candidateReferences($source, $path, $sourceFile)) {
                    return true;
                }
            }
        }
        // CSS commonly uses ../assets/; these relative prefixes do not alter
        // the canonical public path captured after the root boundary.
        preg_match_all('~(?:\.\./)+((?:'.$rootPattern.')/[^\s<>"\'()]+)~i', $text, $relative);
        foreach ($relative[1] as $candidate) {
            if ($this->candidateReferences(rtrim($candidate, ',;]}'), $path, $sourceFile)) {
                return true;
            }
        }
        if ($sourceFile !== null) {
            preg_match_all('~(?:url\(\s*|(?:src|srcset|href|poster|data-src|data-background)\s*=\s*)([^"\'()\s<>]+)~i', $text, $relativeSources);
            foreach ($relativeSources[1] as $candidate) {
                foreach (explode(',', $candidate) as $source) {
                    if ($this->candidateReferences($source, $path, $sourceFile)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private function candidateReferences(string $candidate, string $path, ?string $sourceFile): bool
    {
        if ($this->paths->normalize($candidate) === $path) {
            return true;
        }
        // Preserve legacy public-root references written as ../assets/foo.
        if ($this->paths->normalize(preg_replace('~^(?:\.\./)+~', '', $candidate)) === $path) {
            return true;
        }
        if ($sourceFile === null || preg_match('~^(?:/|[a-z][a-z0-9+.-]*:)~i', $candidate)) {
            return false;
        }
        $base = str_replace('\\', '/', (string) realpath(public_path()));
        $source = str_replace('\\', '/', $sourceFile);
        if ($base === '' || !str_starts_with($source, $base.'/')) {
            return false;
        }
        $relativeDirectory = substr(str_replace('\\', '/', dirname($source)), strlen($base) + 1);
        $candidate = rawurldecode(explode('#', explode('?', html_entity_decode(trim($candidate), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 2)[0], 2)[0]);
        $parts = [];
        foreach (explode('/', $relativeDirectory.'/'.$candidate) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (!$parts) {
                    return false;
                }
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }
        return $this->paths->normalize(implode('/', $parts)) === $path;
    }
}
