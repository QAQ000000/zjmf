<?php

use App\Services\System\DriverLifecycleData;
use Illuminate\Database\Migrations\Migration;

/**
 * The ePay gateway family ships again after an earlier removal conversion
 * retired it. Re-open those channels for administrators who want them; the
 * plugin rows themselves stay disabled until explicitly installed or enabled.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(DriverLifecycleData::class)->ensure();
        app(DriverLifecycleData::class)->restoreReturnedPackage();
    }

    public function down(): void
    {
        // Re-retiring a shipped channel would hide a working payment method.
    }
};
