<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        $column = collect(Schema::getColumns('servers'))->firstWhere('name', 'accesshash');
        if ($column && in_array($column['type_name'], ['char', 'varchar', 'tinytext', 'text'], true)) {
            Schema::table('servers', static function (Blueprint $table) use ($column): void {
                $table->mediumText('accesshash')->nullable($column['nullable'])->comment($column['comment'] ?? '')->change();
            });
        }
    }

    public function down(): void
    {
        // Narrowing the field would truncate stored credentials.
    }
};
