<?php

namespace App\Services\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class AdminOAuthSchema
{
    public static function ensure(): void
    {
        if (Schema::hasTable('admin_oauth_bindings')) {
            return;
        }
        Schema::create('admin_oauth_bindings', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('admin_id');
            $table->string('provider', 32);
            $table->char('application_hash', 64);
            $table->char('subject_hash', 64);
            $table->unique(['admin_id', 'provider'], 'admin_oauth_owner_unique');
            $table->unique(['provider', 'application_hash', 'subject_hash'], 'admin_oauth_subject_unique');
        });
    }

    public static function verify(): void
    {
        if (! Schema::hasColumns('admin_oauth_bindings', ['admin_id', 'provider', 'application_hash', 'subject_hash'])) {
            throw new RuntimeException('Administrator OAuth binding structure is incomplete.');
        }
        $indexes = collect(Schema::getIndexes('admin_oauth_bindings'))->where('unique', true)->pluck('columns');
        if (! $indexes->containsStrict(['admin_id', 'provider'])
            || ! $indexes->containsStrict(['provider', 'application_hash', 'subject_hash'])) {
            throw new RuntimeException('Administrator OAuth binding constraints are incomplete.');
        }
    }
}
