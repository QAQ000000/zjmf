<?php

use App\Services\AgentIntegration\IntegrationSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(IntegrationSchema::class)->ensure();
    }

    public function down(): void
    {
        // Preserve issued credentials and audit history for a later re-upgrade.
    }
};
