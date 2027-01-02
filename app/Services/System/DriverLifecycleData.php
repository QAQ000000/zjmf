<?php

namespace App\Services\System;

use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Converts retired historical driver identities into persistent lifecycle data. */
final class DriverLifecycleData
{
    public const LEGACY_RETIRED = [
        ['gateways', 'paypal'],
        ['oauth', 'qq'], ['oauth', 'weibo'],
    ];

    /**
     * Gateways whose plugin directories are no longer shipped. Stored in the
     * normalised form DriverLifecycle::identity() produces, so repeated conversions
     * stay byte-identical.
     */
    public const REMOVED_FROM_PACKAGE = [
        'alipay', 'wxpay', 'usercustom', 'usercustom16',
    ];

    /**
     * Gateways that returned to the package after an earlier removal conversion
     * marked them retired. Stored in DriverLifecycle::identity() form like
     * REMOVED_FROM_PACKAGE.
     */
    public const RETURNED_TO_PACKAGE = [
        'epayalipay', 'epaybank', 'epayqqpay', 'epaywxpay',
    ];

    public function ensure(): void
    {
        if (!Schema::hasTable(DriverLifecycle::TABLE)) {
            Schema::create(DriverLifecycle::TABLE, static function (Blueprint $table): void {
                $table->id();
                $table->string('module', 32);
                $table->string('name', 128);
                $table->string('state', 16)->default('active');
                $table->unique(['module', 'name'], 'driver_lifecycle_identity');
            });
            // The table did not exist a moment ago; drop the memoised schema answer so
            // the next lookup reads the real table instead of the legacy fallback.
            DriverLifecycle::forgetSchemaState();
        }
        DB::transaction(function (): void {
            $this->normalizeIdentities();
            foreach (self::LEGACY_RETIRED as [$module, $name]) {
                DB::table(DriverLifecycle::TABLE)->insertOrIgnore(['module' => $module, 'name' => $name, 'state' => 'retired']);
            }
            if (!Schema::hasTable('plugin')) {
                return;
            }
            $plugins = DB::table('plugin')->get(['id', 'name', 'module']);
            foreach ($plugins as $row) {
                DB::table(DriverLifecycle::TABLE)->insertOrIgnore([
                    'module' => strtolower($row->module), 'name' => DriverLifecycle::identity($row->name), 'state' => 'active',
                ]);
            }
            $retired = [];
            foreach (DB::table(DriverLifecycle::TABLE)->where('state', 'retired')->get(['module', 'name']) as $row) {
                $retired[$row->module][$row->name] = true;
            }
            $ids = $plugins->filter(static fn ($row): bool =>
                isset($retired[strtolower($row->module)][DriverLifecycle::identity($row->name)]))->pluck('id')->all();
            if ($ids) {
                DB::table('plugin')->whereIn('id', $ids)->where('status', '<>', 0)->update(['status' => 0]);
            }
            $this->clearRetiredDefaults();
        });
        $this->verify();
        app(SiteDataCache::class)->clear();
    }

    private function normalizeIdentities(): void
    {
        $groups = DB::table(DriverLifecycle::TABLE)->orderBy('id')->get()
            ->groupBy(static fn ($row): string => strtolower($row->module).':'.DriverLifecycle::identity($row->name));
        foreach ($groups as $rows) {
            $first = $rows->first();
            $state = $rows->contains('state', 'retired') ? 'retired' : $first->state;
            if ($rows->count() > 1) {
                DB::table(DriverLifecycle::TABLE)->whereIn('id', $rows->skip(1)->pluck('id'))->delete();
            }
            $values = ['module' => strtolower($first->module), 'name' => DriverLifecycle::identity($first->name), 'state' => $state];
            if ($first->module !== $values['module'] || $first->name !== $values['name'] || $first->state !== $state) {
                DB::table(DriverLifecycle::TABLE)->where('id', $first->id)->update($values);
            }
        }
    }

    /**
     * Retire the drivers whose plugin directories were removed from the package.
     *
     * ensure() intentionally keeps an existing "active" row so an administrator's
     * explicit state survives every upgrade. A removed package cannot be opted into,
     * though, so this conversion promotes exactly those identities to retired and
     * disables their leftover plugin rows. It is idempotent and safe to call from
     * both the install migration and the explicit database upgrade.
     */
    public function retireRemovedPackage(): void
    {
        if (!Schema::hasTable(DriverLifecycle::TABLE)) {
            return;
        }
        DB::transaction(function (): void {
            foreach (self::REMOVED_FROM_PACKAGE as $name) {
                DB::table(DriverLifecycle::TABLE)->updateOrInsert(
                    ['module' => 'gateways', 'name' => $name],
                    ['state' => 'retired'],
                );
            }
            $ids = [];
            if (Schema::hasTable('plugin')) {
                $ids = DB::table('plugin')->where('module', 'gateways')->get(['id', 'name'])
                    ->filter(static fn ($row): bool => in_array(DriverLifecycle::identity(strtolower($row->name)), self::REMOVED_FROM_PACKAGE, true))
                    ->pluck('id')->all();
                if ($ids) {
                    DB::table('plugin')->whereIn('id', $ids)->where('status', '<>', 0)->update(['status' => 0]);
                }
            }
            $this->clearRetiredDefaults();
        });
        app(SiteDataCache::class)->clear();
    }

    /**
     * Re-enable the gateways that returned to the package.
     *
     * retireRemovedPackage() promoted these identities to retired and disabled
     * leftover plugin rows. The plugins ship again, so reopen the retired
     * lifecycle rows; already active rows keep their state, and plugin rows stay
     * disabled so a payment channel is never switched on without the
     * administrator's choice. Unlike ensure(), this is a one-time conversion and
     * runs from its own migration, never from a request path.
     */
    public function restoreReturnedPackage(): void
    {
        if (!Schema::hasTable(DriverLifecycle::TABLE)) {
            return;
        }
        DB::transaction(function (): void {
            DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')
                ->whereIn('name', self::RETURNED_TO_PACKAGE)->where('state', 'retired')
                ->update(['state' => 'active']);
        });
        app(SiteDataCache::class)->clear();
    }

    /** Resolve the same gateway names and numeric IDs before and after lifecycle conversion. */
    public function retiredGatewayDefaults(): array
    {
        $defaults = self::REMOVED_FROM_PACKAGE;
        if (!Schema::hasTable('plugin')) {
            return $defaults;
        }

        $retired = [];
        if (Schema::hasTable(DriverLifecycle::TABLE)) {
            foreach (DB::table(DriverLifecycle::TABLE)->whereRaw('LOWER(module) = ?', ['gateways'])->get(['name', 'state']) as $driver) {
                $name = DriverLifecycle::identity($driver->name);
                $retired[$name] = ($retired[$name] ?? false) || $driver->state === 'retired';
            }
        }
        // ensure() seeds missing legacy rows but preserves an explicit active choice.
        foreach (self::LEGACY_RETIRED as [$module, $name]) {
            if ($module === 'gateways') {
                $retired[$name] ??= true;
            }
        }
        foreach (DB::table('plugin')->whereRaw('LOWER(module) = ?', ['gateways'])->get(['id', 'name']) as $plugin) {
            $name = DriverLifecycle::identity($plugin->name);
            if (($retired[$name] ?? false) || in_array($name, self::REMOVED_FROM_PACKAGE, true)) {
                $defaults[] = (string) $plugin->id;
            }
        }

        return $defaults;
    }

    private function clearRetiredDefaults(): void
    {
        if (Schema::hasTable('clients')) {
            DB::table('clients')->whereIn(DB::raw('LOWER(defaultgateway)'), $this->retiredGatewayDefaults())
                ->update(['defaultgateway' => '']);
        }
    }

    public function verify(): void
    {
        if (!Schema::hasColumns(DriverLifecycle::TABLE, ['module', 'name', 'state'])
            || !Schema::hasIndex(DriverLifecycle::TABLE, ['module', 'name'], 'unique')
            || DB::table(DriverLifecycle::TABLE)->whereNotIn('state', ['active', 'retired'])->exists()) {
            throw new RuntimeException('Driver lifecycle metadata is incomplete.');
        }
        foreach (self::LEGACY_RETIRED as [$module, $name]) {
            if (!DB::table(DriverLifecycle::TABLE)->where('module', $module)->where('name', $name)->exists()) {
                throw new RuntimeException('Historical driver lifecycle metadata is incomplete.');
            }
        }
    }
}
