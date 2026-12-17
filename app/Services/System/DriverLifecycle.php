<?php

namespace App\Services\System;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Driver availability survives plugin uninstall, rediscovery and legacy imports. */
final class DriverLifecycle
{
    public const TABLE = 'driver_lifecycles';

    /** Schema existence is process-stable; remembering it here keeps information_schema
     *  out of the per-plugin loop even when the shared/request cache is being cleared. */
    private static ?bool $tableExists = null;

    public static function isRetired(string $module, mixed $name): bool
    {
        if (!is_string($name)) {
            return false;
        }
        $states = app(SiteDataCache::class)->remember('gateways:driver-lifecycles', static function (): array {
            if (!self::tableExists()) {
                $states = [];
                foreach (DriverLifecycleData::LEGACY_RETIRED as [$module, $name]) {
                    $states[self::key($module, $name)] = 'retired';
                }
                return $states;
            }
            $states = [];
            foreach (DB::table(self::TABLE)->get(['module', 'name', 'state']) as $row) {
                $key = self::key($row->module, $row->name);
                if (($states[$key] ?? null) !== 'retired') {
                    $states[$key] = $row->state;
                }
            }
            return $states;
        });

        return ($states[self::key($module, $name)] ?? 'active') === 'retired';
    }

    public static function retire(string $module, string $name): void
    {
        DB::table(self::TABLE)->updateOrInsert(['module' => strtolower($module), 'name' => self::identity($name)], ['state' => 'retired']);
        app(SiteDataCache::class)->clear();
    }

    public static function identity(string $name): string
    {
        return strtolower(cmf_parse_name($name, 1));
    }

    public static function forgetSchemaState(): void
    {
        self::$tableExists = null;
    }

    private static function tableExists(): bool
    {
        return self::$tableExists ??= Schema::hasTable(self::TABLE);
    }

    private static function key(string $module, string $name): string
    {
        return strtolower($module).':'.self::identity($name);
    }
}
