<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $needsOrder = !Schema::hasColumn('auth_rule', 'order');
        $needsLanguageMap = !Schema::hasColumn('auth_rule', 'language_map');

        if ($needsOrder || $needsLanguageMap) {
            Schema::table('auth_rule', function (Blueprint $table) use ($needsOrder, $needsLanguageMap): void {
                if ($needsOrder) {
                    $table->integer('order')->default(0);
                }
                if ($needsLanguageMap) {
                    $table->text('language_map')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Existing installations may have supplied these columns and their data.
    }
};
