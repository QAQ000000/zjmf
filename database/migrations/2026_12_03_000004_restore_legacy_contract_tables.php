<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(\App\Services\Database\LegacyContractSchema::class)->ensure();
    }

    public function down(): void
    {
        // The legacy tables can already hold production records when the repair runs.
    }
};
