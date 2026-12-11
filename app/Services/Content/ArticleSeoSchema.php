<?php

namespace App\Services\Content;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ArticleSeoSchema
{
    public const FIELDS = ['seo_title', 'seo_description'];

    public function ensure(): void
    {
        if (!Schema::hasTable('news_menu')) {
            return;
        }

        $columns = array_column(Schema::getColumns('news_menu'), null, 'name');
        $missing = array_diff(self::FIELDS, array_keys($columns));
        if ($missing !== []) {
            Schema::table('news_menu', static function (Blueprint $table) use ($missing): void {
                foreach ($missing as $field) {
                    $table->string($field, 255)->charset('utf8mb4')->default('');
                }
            });
        }
        if (self::hasLegacyKeywords($columns)) {
            $this->upgradeKeywords($columns['keywords']);
        }
    }

    public function verify(): void
    {
        if (!Schema::hasTable('news_menu')) {
            return;
        }

        $columns = array_column(Schema::getColumns('news_menu'), null, 'name');
        if (array_diff(self::FIELDS, array_keys($columns)) || self::hasLegacyKeywords($columns)) {
            throw new RuntimeException('Article SEO structure is incomplete.');
        }
    }

    private static function hasLegacyKeywords(array $columns): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            && preg_match('/^utf8(?:mb3)?_/', $columns['keywords']['collation'] ?? '') === 1;
    }

    private function upgradeKeywords(array $column): void
    {
        if (!preg_match('/^varchar\((\d+)\)$/', $column['type'], $length)) {
            throw new RuntimeException('Article keywords must be a VARCHAR column.');
        }

        $collation = preg_replace('/^utf8(?:mb3)?_/', 'utf8mb4_', $column['collation']);
        if (!DB::query()->fromRaw('information_schema.COLLATIONS')->where('COLLATION_NAME', $collation)->exists()) {
            $collation = 'utf8mb4_general_ci';
        }
        $default = $column['default'];
        if ($default !== null) {
            $connection = DB::connection();
            // MariaDB returns the SQL literal in information_schema, while MySQL returns its value.
            $default = DB::raw($connection->isMaria() ? $default : $connection->getPdo()->quote($default));
        }
        Schema::table('news_menu', static function (Blueprint $table) use ($column, $length, $collation, $default): void {
            $table->string('keywords', (int) $length[1])->charset('utf8mb4')->collation($collation)
                ->nullable($column['nullable'])->default($default)->comment($column['comment'])->change();
        });
    }
}
