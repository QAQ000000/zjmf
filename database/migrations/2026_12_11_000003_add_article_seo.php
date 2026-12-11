<?php

use App\Services\Content\ArticleSeoSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(ArticleSeoSchema::class)->ensure();
        app(ArticleSeoSchema::class)->verify();
    }

    public function down(): void
    {
        // Preserve article metadata across application rollbacks.
    }
};
