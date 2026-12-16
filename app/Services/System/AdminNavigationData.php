<?php

namespace App\Services\System;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Converts the legacy menu catalog once; request-time navigation only reads its metadata. */
final class AdminNavigationData
{
    private array $catalog;

    public function __construct()
    {
        $this->catalog = require database_path('legacy/admin-navigation-v1.php');
    }

    public function layoutReview(bool $lock = false): array
    {
        if (!Schema::hasTable('auth_rule')) {
            return [];
        }
        $rules = DB::table('auth_rule')->when($lock, fn ($query) => $query->lockForUpdate())
            ->where('app', 'admin')->where('is_display', 1)->where('status', 1)
            ->orderBy('id')->get()->mapWithKeys(static fn ($rule) => [$rule->id => (array) $rule])->all();
        $children = $this->children($rules);
        $review = [];
        foreach ($rules as $id => $rule) {
            $metadata = $this->decode($rule['navigation'] ?? null);
            if ((int) $rule['pid'] !== 0 || !isset($children[$id]) || $this->retired($rule)) {
                continue;
            }
            $current = $metadata['presentation'] ?? null;
            $expected = $this->presentation($rule);
            if (($current !== null && $current !== $expected) || ($metadata['legacy_layout_review'] ?? false)
                || ($metadata === [] && $this->unknownRoot($rule))) {
                $review[] = ['id' => $id, 'name' => $rule['name'], 'url' => $rule['url'],
                    'current' => $current, 'suggested' => $expected];
            }
        }
        return $review;
    }

    private function unknownRoot(array $rule): bool
    {
        return (int) $rule['pid'] === 0 && !isset($this->catalog['presentation'][$this->identity($rule['name'])]);
    }

    private function presentation(array $rule): string
    {
        return (int) $rule['pid'] === 0
            ? ($this->catalog['presentation'][$this->identity($rule['name'])] ?? 'sidebar') : 'sidebar';
    }

    public function ensure(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }
        app(AdminNavigationSchema::class)->ensure();
        DB::transaction(function (): void {
            $rules = $this->rows();
            $before = $rules;
            $legacy = array_fill_keys(array_keys(array_filter($rules,
                fn (array $rule): bool => $this->decode($rule['navigation'] ?? null) === [])), true);
            $children = $this->children($rules);
            foreach ($rules as $id => $rule) {
                if (isset($legacy[$id]) && (int) $rule['pid'] === 0
                    && $this->retired($rule) && $this->hasResource($id, $rules, $children)) {
                    $rules[$id]['name'] = 'resources';
                    $labels = NavigationLabels::resources();
                    $rules[$id]['title'] = $labels['chinese'];
                    $rules[$id]['language_map'] = $this->json($labels + $this->decode($rule['language_map'] ?? null));
                    $rules[$id]['url'] = '';
                }
            }
            // The first conversion left the retired market feedback links visible.
            $feedback = array_filter($rules, fn (array $rule): bool => $rule['app'] === 'admin'
                && in_array(LegacyNavigationUrl::externalDestination($rule['url'] ?? ''), $this->catalog['feedback_links'], true));
            $hidden = $this->retiredIds($feedback, $children);
            $retired = $this->retiredIds(array_intersect_key($rules, $legacy), $children);
            foreach ($rules as $id => &$rule) {
                if (isset($hidden[$id]) && $rule['app'] === 'admin') {
                    $rule['is_display'] = 0;
                }
                if (!isset($legacy[$id])) {
                    continue;
                }
                if (isset($retired[$id])) {
                    $rule['is_display'] = 0;
                }
                if (!$this->external($rule['url'] ?? '') && LegacyNavigationUrl::internalPath($rule['url'] ?? '') === $this->catalog['credit_history_path']) {
                    $labels = NavigationLabels::creditHistory();
                    $rule['title'] = $labels['chinese'];
                    $rule['language_map'] = $this->json($labels + $this->decode($rule['language_map'] ?? null));
                }
                $metadata = [
                    'presentation' => $this->presentation($rule),
                    'target' => $this->external($rule['url'] ?? '') ? 'external' : 'internal',
                ];
                if (isset($children[$id]) && !isset($retired[$id]) && $this->unknownRoot($rule)) {
                    $metadata['legacy_layout_review'] = true;
                }
                $audience = $this->catalog['audiences'][$this->identity($rule['name'])] ?? null;
                if ($audience !== null) {
                    $metadata['audience'] = $audience;
                }
                if (!empty($children[$id]) && (trim((string) ($rule['url'] ?? '')) === ''
                    || $this->hasDestination($id, (string) $rule['url'], $rules, $children))) {
                    $metadata['inherit'] = true;
                }
                $rule['navigation'] = $this->json($metadata);
            }
            unset($rule);
            foreach ($rules as $id => $rule) {
                $values = array_intersect_key($rule, array_flip(['is_display', 'name', 'title', 'url', 'language_map', 'navigation']));
                $changed = array_filter($values, static fn ($value, $field) => $value !== ($before[$id][$field] ?? null), ARRAY_FILTER_USE_BOTH);
                if ($changed) {
                    DB::table('auth_rule')->where('id', $id)->update($changed);
                }
            }
            $this->verify();
        });
        app(SiteDataCache::class)->clear();
    }

    public function verify(): void
    {
        app(AdminNavigationSchema::class)->verify();
        foreach ($this->rows() as $rule) {
            $metadata = $this->decode($rule['navigation'] ?? null);
            if (!in_array($metadata['presentation'] ?? null, ['sidebar', 'dropdown'], true)
                || !in_array($metadata['target'] ?? null, ['internal', 'external'], true)) {
                throw new RuntimeException('Admin navigation metadata is incomplete.');
            }
        }
    }

    private function rows(): array
    {
        return DB::table('auth_rule')->orderBy('order')->orderBy('id')->get()
            ->mapWithKeys(static fn ($rule) => [$rule->id => (array) $rule])->all();
    }

    private function children(array $rules): array
    {
        $children = [];
        foreach ($rules as $id => $rule) {
            $children[$rule['pid']][] = $id;
        }
        return $children;
    }

    private function retiredIds(array $rules, array $children): array
    {
        $retired = [];
        $pending = [];
        foreach ($rules as $id => $rule) {
            if ($this->retired($rule)) {
                $pending[] = $id;
            }
        }
        while ($pending) {
            $id = array_pop($pending);
            if (isset($retired[$id])) {
                continue;
            }
            $retired[$id] = true;
            array_push($pending, ...($children[$id] ?? []));
        }
        return $retired;
    }

    private function retired(array $rule): bool
    {
        $name = $this->identity($rule['name']);
        $parts = explode('\\', explode('::', $name, 2)[0]);
        $controller = array_pop($parts);
        if ($parts === ['app', 'admin', 'controller'] && in_array($controller, $this->catalog['retired_controllers'], true)) {
            return true;
        }
        if (array_intersect($parts, ['addons', 'behavior']) || in_array($name, $this->catalog['retired_identities'], true)) {
            return true;
        }
        $url = trim((string) ($rule['url'] ?? ''));
        return $this->external($url)
            ? in_array(LegacyNavigationUrl::externalDestination($url), [...$this->catalog['retired_links'], ...$this->catalog['feedback_links']], true)
            : in_array(strtolower(LegacyNavigationUrl::internalPath($url) ?? ''), $this->catalog['retired_paths'], true);
    }

    private function hasResource(int $id, array $rules, array $children, array $seen = []): bool
    {
        if (isset($seen[$id])) {
            return false;
        }
        $seen[$id] = true;
        foreach ($children[$id] ?? [] as $child) {
            $name = strtolower(str_replace('\\\\', '\\', (string) $rules[$child]['name']));
            if (!empty($rules[$child]['status']) && !empty($rules[$child]['is_display'])
                && (explode('::', $name, 2)[0] === $this->catalog['resource_controller']
                    || $this->hasResource($child, $rules, $children, $seen))) {
                return true;
            }
        }
        return false;
    }

    private function hasDestination(int $id, string $url, array $rules, array $children): bool
    {
        foreach ($children[$id] ?? [] as $child) {
            if (!empty($rules[$child]['is_display']) && !empty($rules[$child]['status'])
                && ($rules[$child]['url'] ?? '') === $url) {
                return true;
            }
        }
        return false;
    }

    private function external(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) && $host !== '';
    }

    private function identity(string $name): string
    {
        return strtolower(str_replace('\\\\', '\\', $name));
    }

    private function decode(?string $value): array
    {
        $decoded = json_decode($value ?? '', true);
        return is_array($decoded) ? $decoded : [];
    }

    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
