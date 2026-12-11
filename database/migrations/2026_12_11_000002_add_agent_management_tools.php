<?php

use App\Services\AgentIntegration\ManagementSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(ManagementSchema::class)->ensure();
        app(ManagementSchema::class)->verify();
    }

    public function down(): void
    {
        // Preserve request replay records and the transactional article engine.
    }
};
