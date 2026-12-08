<?php

namespace App\Console\Commands;

use App\Services\Bots\BotNotificationDefaults;
use App\Services\Bots\BotTemplateSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BotTemplateDefaultsCommand extends Command
{
    protected $signature = 'zjmf:bots:templates';
    protected $description = 'Add missing robot notification defaults without changing existing templates';

    public function handle(BotTemplateSchema $schema, BotNotificationDefaults $defaults): int
    {
        $schema->verify();
        $count = DB::transaction(static function () use ($defaults): int {
            $before = DB::table('email_templates')->count();
            $defaults->ensure();
            return DB::table('email_templates')->count() - $before;
        });
        $this->info('Added '.$count.' robot templates. Existing templates preserved.');

        return self::SUCCESS;
    }
}
