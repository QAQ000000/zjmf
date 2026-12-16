<?php

namespace App\Services\System;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class AdminNavigationSchema
{
    public function ensure(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }
        $missing = array_diff(['order', 'language_map', 'navigation'], Schema::getColumnListing('auth_rule'));
        if ($missing) {
            Schema::table('auth_rule', static function (Blueprint $table) use ($missing): void {
                foreach ($missing as $column) {
                    if ($column === 'order') {
                        $table->integer($column)->default(0);
                    } else {
                        $table->text($column)->nullable();
                    }
                }
            });
        }
        if (Schema::hasTable('nav') && !Schema::hasColumn('nav', 'availability')) {
            Schema::table('nav', static fn (Blueprint $table) => $table->string('availability', 64)->default(''));
        }
    }

    public function verify(): void
    {
        if (!Schema::hasColumns('auth_rule', ['order', 'language_map', 'navigation'])) {
            throw new RuntimeException('Admin navigation metadata structure is incomplete.');
        }
        if (Schema::hasTable('nav') && !Schema::hasColumn('nav', 'availability')) {
            throw new RuntimeException('Client navigation availability structure is incomplete.');
        }
    }
}
