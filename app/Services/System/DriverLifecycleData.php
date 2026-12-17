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
        // Gateways whose plugin directories were removed from the package.
        // Stored in the normalised form DriverLifecycle::identity() produces, so repeated
        // conversions stay byte-identical.
        ['gateways', 'alipay'], ['gateways', 'wxpay'],
        ['gateways', 'epayalipay'], ['gateways', 'epaybank'],
        ['gateways', 'epayqqpay'], ['gateways', 'epaywxpay'],
        ['gateways', 'usercustom'], ['gateways', 'usercustom16'],
        ['oauth', 'qq'], ['oauth', 'weibo'],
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
