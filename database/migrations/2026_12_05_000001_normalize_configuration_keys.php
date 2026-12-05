<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $preview = app(\App\Services\Settings\ConfigurationNormalization::class)->preview();
        if ($preview['duplicate_keys'] || $preview['oversized_keys']) {
            throw new RuntimeException('Resolve oversized keys and run zjmf:normalize-configuration --apply during maintenance before migrating.');
        }
        $collation = collect(Schema::getColumns('configuration'))->firstWhere('name', 'setting')['collation'] ?? null;
        Schema::table('configuration', static function (Blueprint $table) use ($collation): void {
            $column = $table->string('setting', 191)->nullable(false);
            if ($collation) {
                $column->collation($collation);
            }
            $column->change();
        });
        foreach (Schema::getIndexes('configuration') as $index) {
            if ($index['unique'] && $index['columns'] === ['setting']) {
                return;
            }
        }
        Schema::table('configuration', static fn (Blueprint $table) => $table->unique('setting', 'configuration_setting_unique'));
    }

    public function down(): void
    {
        foreach (Schema::getIndexes('configuration') as $index) {
            if ($index['name'] === 'configuration_setting_unique') {
                Schema::table('configuration', static fn (Blueprint $table) => $table->dropUnique('configuration_setting_unique'));
            }
        }
        Schema::table('configuration', static fn (Blueprint $table) => $table->text('setting')->change());
    }
};
