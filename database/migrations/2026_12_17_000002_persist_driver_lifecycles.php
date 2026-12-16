<?php

use App\Services\System\DriverLifecycleData;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(DriverLifecycleData::class)->ensure();
    }

    public function down(): void
    {
        // Keep retired driver identities so uninstall/reinstall cannot revive them.
    }
};
