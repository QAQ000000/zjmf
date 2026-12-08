<?php

namespace App\Services\Bots;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class BotTemplateSchema
{
    public function ensure(): void
    {
        if (!Schema::hasColumn('email_templates', 'bot_message')) {
            Schema::table('email_templates', static function (Blueprint $table): void {
                $table->mediumText('bot_message')->charset('utf8mb4')->collation('utf8mb4_unicode_ci')->nullable();
                $table->boolean('bot_disabled')->default(false);
            });
        } elseif (!Schema::hasColumn('email_templates', 'bot_disabled')) {
            Schema::table('email_templates', static fn (Blueprint $table) => $table->boolean('bot_disabled')->default(false));
        }
    }

    public function verify(): void
    {
        if (!Schema::hasColumns('email_templates', ['bot_message', 'bot_disabled'])) {
            throw new \RuntimeException('Robot template structure is incomplete.');
        }
    }
}
