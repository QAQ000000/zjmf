<?php

namespace App\Services\Settings;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ConfigurationStore
{
    public function save(array $values): void
    {
        if ($values === []) {
            return;
        }
        DB::transaction(function () use ($values): void {
            $now = time();
            $unique = app(SiteDataCache::class)->remember('configuration_schema:unique', static function (): bool {
                foreach (Schema::getIndexes('configuration') as $index) {
                    if ($index['unique'] && $index['columns'] === ['setting']) {
                        return true;
                    }
                }
                return false;
            });
            $rows = [];
            foreach ($values as $setting => $value) {
                $rows[] = ['setting' => $setting, 'value' => $value ?? '', 'create_time' => $now, 'update_time' => 0];
            }
            if ($unique) {
                DB::table('configuration')->upsert($rows, ['setting'], ['value', 'update_time' => DB::raw((string) $now)]);
                return;
            }
            // Old installations remain writable until the unique-key migration is applied.
            $existing = DB::table('configuration')->whereIn('setting', array_keys($values))->lockForUpdate()->pluck('setting')->all();
            foreach ($rows as $row) {
                if (in_array($row['setting'], $existing, true)) {
                    DB::table('configuration')->where('setting', $row['setting'])->update(['value' => $row['value'], 'update_time' => $now]);
                } else {
                    DB::table('configuration')->insert($row);
                }
            }
        });
    }
}
