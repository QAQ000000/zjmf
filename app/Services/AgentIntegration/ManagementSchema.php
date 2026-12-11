<?php

namespace App\Services\AgentIntegration;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ManagementSchema
{
    public const OPERATIONS = 'agent_tool_operations';

    public function ensure(): void
    {
        if (self::mysql() && Schema::hasTable('news_menu') && !self::innoDb('news_menu')) {
            $table = DB::connection()->getQueryGrammar()->wrapTable('news_menu');
            DB::statement("ALTER TABLE $table ENGINE=InnoDB");
        }

        if (!self::operationsAvailable()) {
            Schema::create(self::OPERATIONS, static function (Blueprint $table): void {
                $table->engine('InnoDB');
                $table->id();
                $table->unsignedBigInteger('credential_id');
                $table->string('tool', 64);
                $table->char('key_hash', 64);
                $table->char('payload_hash', 64);
                $table->json('result')->nullable();
                $table->unsignedBigInteger('created_at');
                $table->unique(['credential_id', 'tool', 'key_hash'], 'agent_tool_operation_key');
            });
        }
    }

    public function verify(): void
    {
        if (!Schema::hasColumns(self::OPERATIONS, ['id', 'credential_id', 'tool', 'key_hash', 'payload_hash', 'result', 'created_at'])
            || !Schema::hasIndex(self::OPERATIONS, ['credential_id', 'tool', 'key_hash'], 'unique')
            || (Schema::hasTable('news_menu') && !self::articlesWritable())) {
            throw new RuntimeException('Agent management upgrade structure is incomplete.');
        }
    }

    public static function operationsAvailable(): bool
    {
        return Schema::hasTable(self::OPERATIONS);
    }

    public static function articlesWritable(): bool
    {
        return self::mysql() ? self::innoDb('news_menu', 'news') : Schema::hasTable('news_menu') && Schema::hasTable('news');
    }

    private static function innoDb(string ...$tables): bool
    {
        $connection = DB::connection();
        $prefix = $connection->getTablePrefix();

        return DB::table(DB::raw('information_schema.TABLES'))->where('TABLE_SCHEMA', $connection->getDatabaseName())
            ->whereIn('TABLE_NAME', array_map(static fn ($table) => $prefix.$table, $tables))
            ->where('ENGINE', 'InnoDB')->count() === count($tables);
    }

    private static function mysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
