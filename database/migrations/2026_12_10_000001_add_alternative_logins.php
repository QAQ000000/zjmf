<?php

use App\Services\Security\AlternativeLoginSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(AlternativeLoginSchema::class)->ensure();
    }

    public function down(): void
    {
        // Preserve bound credentials and administrator template edits.
    }
};
