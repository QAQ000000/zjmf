<?php

namespace App\Services\Catalog;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CatalogPublicationSchema
{
    public const TABLE = 'catalog_publications';

    public static function available(): bool
    {
        $key = self::cacheKey();
        $attributes = request()->attributes;
        if (!$attributes->has($key)) {
            $attributes->set($key, Schema::hasTable(self::TABLE));
        }
        return $attributes->get($key);
    }

    public function ensure(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, static function (Blueprint $table): void {
                $table->id();
                $table->string('subject_type', 16);
                $table->unsignedInteger('subject_id');
                $table->string('publish_mode', 8);
                $table->string('seo_title', 255)->default('');
                $table->text('seo_description');
                $table->text('seo_keywords');
                $table->string('product_title_template', 255)->default('');
                $table->text('product_description_template');
                $table->text('content_markdown');
                $table->unsignedInteger('created_at');
                $table->unsignedInteger('updated_at');
                $table->unique(['subject_type', 'subject_id'], 'catalog_publications_subject_unique');
                $table->index(['subject_type', 'publish_mode', 'subject_id'], 'catalog_publications_visibility');
            });
        }
        request()->attributes->set(self::cacheKey(), true);
    }

    private static function cacheKey(): string
    {
        $connection = DB::connection();
        return self::class.'.'.sha1($connection->getDatabaseName().'|'.$connection->getTablePrefix());
    }
}
