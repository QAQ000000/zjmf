<?php

use App\Services\System\AdminNavigationData;
use App\Services\System\ClientNavigationData;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminNavigationData::class)->ensure();
        app(ClientNavigationData::class)->ensure();
    }

    public function down(): void
    {
        // Preserve existing permission IDs, assignments and reconciled menu data.
    }
};
