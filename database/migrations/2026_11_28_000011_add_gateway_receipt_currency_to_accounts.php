<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accounts')) {
            return;
        }

        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('gateway_currency', 3)->nullable();
            $table->decimal('gateway_amount', 10, 2)->nullable();
            $table->decimal('gateway_rate', 24, 12)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('accounts', 'gateway_currency')) {
            Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn([
                'gateway_currency', 'gateway_amount', 'gateway_rate',
            ]));
        }
    }
};
