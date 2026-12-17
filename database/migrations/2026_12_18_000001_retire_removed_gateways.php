<?php

use App\Services\System\DriverLifecycle;
use App\Services\System\DriverLifecycleData;
use Illuminate\Database\Migrations\Migration;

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
    public function up(): void
    {
        app(DriverLifecycleData::class)->ensure();
        app(DriverLifecycleData::class)->retireRemovedPackage();
    }

    public function down(): void
    {
        // Restoring a removed channel would re-expose a payment method with no class.
    }
};
