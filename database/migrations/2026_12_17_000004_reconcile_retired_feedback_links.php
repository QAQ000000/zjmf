<?php

use App\Services\System\AdminNavigationData;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminNavigationData::class)->ensure();
    }

    public function down(): void
    {
        // Existing visibility choices cannot be reconstructed from the current rows.
    }
};
