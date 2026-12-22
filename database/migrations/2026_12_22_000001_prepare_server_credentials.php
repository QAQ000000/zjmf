<?php

use App\Support\Credentials\CredentialKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        CredentialKey::initialize();
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        foreach (['host', 'servers', 'upper_reaches_res'] as $name) {
            $column = collect(Schema::getColumns($name))->firstWhere('name', 'password');
            if ($column && preg_match('/^varchar\((\d+)\)/i', $column['type'], $match) && (int) $match[1] < 2048) {
                Schema::table($name, static function (Blueprint $table) use ($column): void {
                    $table->string('password', 2048)->nullable($column['nullable'])->default($column['default'] ?? '')
                        ->comment($column['comment'] ?? '')->change();
                });
            }
        }
        foreach (['cart_session' => 'cart_data', 'zjmf_pushhost' => 'post_data'] as $name => $field) {
            $column = collect(Schema::getColumns($name))->firstWhere('name', $field);
            if ($column && in_array($column['type_name'], ['text', 'tinytext'], true)) {
                Schema::table($name, static function (Blueprint $table) use ($field, $column): void {
                    $table->mediumText($field)->nullable($column['nullable'])->comment($column['comment'] ?? '')->change();
                });
            }
        }
    }

    public function down(): void
    {
        // A smaller column could truncate credentials. The site key must survive rollback.
    }
};
