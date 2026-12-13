<?php

use App\Services\Security\AdminOAuthSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        AdminOAuthSchema::ensure();
    }

    public function down(): void
    {
        // Retain administrator bindings across application rollbacks.
    }
};
