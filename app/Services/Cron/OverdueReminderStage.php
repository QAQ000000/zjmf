<?php

namespace App\Services\Cron;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class OverdueReminderStage
{
    private const NAMES = ['first', 'second', 'third'];

    private function __construct(
        public int $number,
        public string $name,
        private int $previous,
        private int $cutoff,
        private bool $credit,
    ) {}

    public static function fromConfig(array $config, int $index, bool $credit = false): ?self
    {
        $prefix = $credit ? 'cron_credit_limit_invoice' : 'cron_invoice';
        $previous = 0;
        foreach (self::NAMES as $position => $name) {
            $days = (int) ($config["{$prefix}_{$name}_overdue_email"] ?? 0);
            if ($days <= 0) {
                continue;
            }
            if ($position === $index) {
                $start = CronEffects::strtotime("-{$days} days", CronEffects::strtotime(CronEffects::date('Y-m-d')));

                return new self($index + 1, $name, $previous, CronEffects::strtotime('+1 day -1 second', $start), $credit);
            }
            $previous = $position + 1;
        }

        return null;
    }

    public function candidates(Builder $invoices): Builder
    {
        // due_email_times 保存已发送或入队的最高阶段号。停用的阶段不阻塞后续提醒。
        return $invoices->addSelect('i.due_time', 'i.due_email_times')
            ->where('i.due_time', '<=', $this->cutoff)
            ->whereBetween('i.due_email_times', [$this->previous, $this->number - 1]);
    }

    public function record(CronTaskContext $context, object $invoice, mixed $reply): void
    {
        $result = CronMailResult::fromReply($reply);
        $label = $this->credit ? '信用额账单逾期提醒' : '账单逾期提醒';
        $message = "{$label} - User ID:{$invoice->uid} Invoice ID:{$invoice->id} 第{$this->number}阶段邮件提醒";
        if ($result->accepted()) {
            $updated = DB::table('invoices')->where([
                'id' => $invoice->id, 'uid' => $invoice->uid, 'status' => 'Unpaid', 'delete_time' => 0,
                'due_time' => $invoice->due_time, 'due_email_times' => $invoice->due_email_times,
            ])->update(['due_email_times' => $this->number]);
            if ($updated === 1) {
                $context->audit($this->credit ? 11 : 12, 0, 1);
            } else {
                CronEffects::active_log_final($message.$result->value.'，账单状态已变更，未推进提醒阶段', $invoice->uid, 5);

                return;
            }
        }
        CronEffects::active_log_final($message.$result->value, $invoice->uid, 5);
    }
}
