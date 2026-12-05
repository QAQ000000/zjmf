<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('credit')) {
            return;
        }
        foreach (['operation_type', 'invoice_id'] as $column) {
            if (!Schema::hasColumn('credit', $column)) {
                Schema::table('credit', static function (Blueprint $table) use ($column): void {
                    if ($column === 'operation_type') {
                        $table->string('operation_type', 32)->default('');
                    } else {
                        $table->integer('invoice_id')->default(0);
                    }
                });
            }
        }
        foreach (Schema::getIndexes('credit') as $index) {
            if (array_slice($index['columns'], 0, 2) === ['invoice_id', 'operation_type']) {
                return;
            }
        }
        Schema::table('credit', static fn (Blueprint $table) => $table->index(['invoice_id', 'operation_type', 'id'], 'idx_credit_invoice_operation'));
    }

    public function down(): void
    {
        if (!Schema::hasTable('credit')) {
            return;
        }
        foreach (Schema::getIndexes('credit') as $index) {
            if ($index['name'] === 'idx_credit_invoice_operation') {
                Schema::table('credit', static fn (Blueprint $table) => $table->dropIndex('idx_credit_invoice_operation'));
            }
        }
        foreach (['operation_type', 'invoice_id'] as $column) {
            if (Schema::hasColumn('credit', $column)) {
                Schema::table('credit', static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
