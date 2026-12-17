<?php

namespace App\Services\System;

use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Converts legacy system-page metadata during installation or explicit upgrade. */
final class ClientNavigationData
{
    private const LEGACY_LABELS = [
        '信用额', '信用額', '信用额账单', '信用額帳單', '信用账单', '信用帳單',
        'Credit', 'Credit limit', 'Credit Limit', 'Credit bill', 'Credit Bill',
    ];

    public function ensure(): void
    {
        if (!Schema::hasTable('nav')) {
            return;
        }
        if (!Schema::hasColumn('nav', 'availability')) {
            Schema::table('nav', static fn (Blueprint $table) => $table->string('availability', 64)->default(''));
        }
        DB::transaction(function (): void {
            $converted = [];
            foreach ($this->pendingCreditEntries(lock: true) as $row) {
                $row = (array) $row;
                $converted[$row['id']] = $row;
                $canonical = in_array($row['name'], self::LEGACY_LABELS, true);
                $changes = ['availability' => 'credit-history', 'lang' => $this->languages($row['lang'] ?? '', $canonical)];
                if ($canonical) {
                    $changes['name'] = NavigationLabels::creditHistory()['chinese'];
                }
                DB::table('nav')->where('id', $row['id'])->update($changes);
            }
            if ($converted !== [] && Schema::hasTable('menus')) {
                DB::table('menus')->orderBy('id')->chunkById(100, function ($menus) use ($converted): void {
                    foreach ($menus as $menu) {
                        $tree = $menu->nav_list ? json_decode($menu->nav_list, true, 512, JSON_THROW_ON_ERROR) : [];
                        $updated = $this->convertTree($tree, $converted);
                        if ($tree !== $updated) {
                            DB::table('menus')->where('id', $menu->id)->update([
                                'nav_list' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            ]);
                        }
                    }
                });
            }
        });
        app(SiteDataCache::class)->clear();
    }

    public function verify(): void
    {
        if (!Schema::hasTable('nav')) {
            return;
        }
        if (!Schema::hasColumn('nav', 'availability') || $this->pendingCreditEntries()->isNotEmpty()) {
            throw new RuntimeException('Client navigation metadata is incomplete.');
        }
    }

    private function pendingCreditEntries(bool $lock = false): \Illuminate\Support\Collection
    {
        $query = DB::table('nav')->where('plugin', '')->where('nav_type', 0)
            ->where('menu_type', 1)->where('availability', '')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->get()->filter(static fn ($row): bool => in_array(
            LegacyNavigationUrl::internalPath($row->url), ['credit', 'creditlimit'], true));
    }

    private function convertTree(array $tree, array $converted): array
    {
        foreach ($tree as &$entry) {
            if (isset($converted[$entry['id'] ?? null])) {
                $entry['availability'] = 'credit-history';
                $canonical = in_array($entry['name'] ?? '', self::LEGACY_LABELS, true);
                if ($canonical) {
                    $entry['name'] = NavigationLabels::creditHistory()['chinese'];
                }
                if (!empty($entry['lang'])) {
                    $languages = $this->languages($entry['lang'], $canonical);
                    $entry['lang'] = is_array($entry['lang']) ? json_decode($languages, true) : $languages;
                }
            }
            if (!empty($entry['son'])) {
                $entry['son'] = $this->convertTree($entry['son'], $converted);
            }
        }
        return $tree;
    }

    private function languages(mixed $value, bool $defaults): string
    {
        $languages = is_array($value) ? $value : ($value ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : []);
        foreach (NavigationLabels::creditHistory() as $locale => $label) {
            if (($defaults && !isset($languages[$locale])) || in_array($languages[$locale] ?? null, self::LEGACY_LABELS, true)) {
                $languages[$locale] = $label;
            }
        }
        return json_encode($languages, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
