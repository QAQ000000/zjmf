<?php

use App\Services\Database\RefactorUpgradeSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(RefactorUpgradeSchema::class)->configuration();
    }

    public function down(): void
    {
        app(RefactorUpgradeSchema::class)->revert('configuration');
    }
};
