<?php

use App\Services\System\DriverLifecycle;
use App\Services\System\DriverLifecycleData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Alipay/WeChat drivers, the ePay variants and both UserCustom templates are
 * no longer shipped. Their plugin rows survive an upgrade, so an existing site
 * would keep offering payment channels whose classes cannot be resolved.
 *
 * This is a one-time conversion: it only promotes rows that are still active and
 * are named in the removed list. Later administrator choices are left alone.
 */
return new class extends Migration
{
    /** Normalised identities, matching DriverLifecycle::identity(). */
    private const REMOVED = ['alipay', 'wxpay', 'epayalipay', 'epaybank', 'epayqqpay', 'epaywxpay', 'usercustom', 'usercustom16'];

    public function up(): void
    {
        if (!Schema::hasTable('plugin')) {
            return;
        }
        app(DriverLifecycleData::class)->ensure();
        DB::transaction(static function (): void {
            foreach (self::REMOVED as $name) {
                DB::table(DriverLifecycle::TABLE)->updateOrInsert(
                    ['module' => 'gateways', 'name' => $name],
                    ['state' => 'retired'],
                );
            }
            $ids = DB::table('plugin')->where('module', 'gateways')->get(['id', 'name'])
                ->filter(static fn ($row): bool => in_array(DriverLifecycle::identity(strtolower($row->name)), self::REMOVED, true))
                ->pluck('id')->all();
            if ($ids) {
                DB::table('plugin')->whereIn('id', $ids)->where('status', '<>', 0)->update(['status' => 0]);
            }
        });
        app(\App\Support\SiteDataCache::class)->clear();
    }

    public function down(): void
    {
        // Restoring a removed channel would re-expose a payment method with no class.
    }
};