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
        'alipay', 'wxpay', 'epayalipay', 'epaybank', 'epayqqpay', 'epaywxpay',
        'usercustom', 'usercustom16',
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
            // A client pointing at a channel that no longer exists would be rejected on
            // the next profile save and silently re-routed at checkout, so clear the
            // selection the same way the PayPal retirement did.
            if (Schema::hasTable('clients')) {
                $removed = array_map(static fn (string $name): string => strtolower($name), self::REMOVED_FROM_PACKAGE);
                $ids = array_map('strval', $ids);
                $placeholders = implode(',', array_fill(0, count($removed), '?'));
                DB::table('clients')->where(static function ($query) use ($placeholders, $removed, $ids): void {
                    $query->whereRaw('LOWER(defaultgateway) IN ('.$placeholders.')', $removed);
                    if ($ids !== []) {
                        $query->orWhereIn('defaultgateway', $ids);
                    }
                })->update(['defaultgateway' => '']);
            }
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
            // A client pointing at a channel that no longer exists would be rejected on
            // the next profile save and silently re-routed at checkout, so clear the
            // selection the same way the PayPal retirement did.
            if (Schema::hasTable('clients')) {
                $removed = self::REMOVED_FROM_PACKAGE;
                $placeholders = implode(',', array_fill(0, count($removed), '?'));
                DB::table('clients')->where(static function ($query) use ($placeholders, $removed, $ids): void {
                    $query->whereRaw('LOWER(defaultgateway) IN ('.$placeholders.')', $removed);
                    if ($ids !== []) {
                        $query->orWhereIn('defaultgateway', array_map('strval', $ids));
                    }
                })->update(['defaultgateway' => '']);
            }
        });
        app(SiteDataCache::class)->clear();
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
