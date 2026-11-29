<?php

namespace App\Console\Commands;

use App\Services\Logic\SmsTemplateApproval;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RefreshNotificationTemplatesCommand extends Command
{
    protected $signature = 'zjmf:refresh-notification-templates';

    protected $description = 'Add missing legacy email and SMS templates and request approval for new SMS templates';

    public function handle(): int
    {
        try {
            DB::transaction(function (): void {
                DB::table('configuration')->where('setting', 'update_last_version')->lockForUpdate()->value('value');
                upgradeEmilTemplate();
            });

            DB::transaction(function (): void {
                DB::table('configuration')->where('setting', 'update_last_version')->lockForUpdate()->value('value');
                $ids = upgradeSmsTemplate();
                if ($ids !== []) {
                    SmsTemplateApproval::submit($ids, strtolower(configuration('sms_operator')));
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Notification templates are up to date.');

        return self::SUCCESS;
    }
}
