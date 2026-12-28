<?php

namespace App\Console\Commands;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\PaidUpstreamRenewal;
use App\Services\Upstream\ExpiryUpstream;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class RestoreRenewalBaselineCommand extends Command
{
    protected $signature = 'zjmf:restore-renewal-baseline
        {item : 本地续费账单明细 ID}
        {invoice : 原上游账单 ID}
        {host : 原上游实例 ID}
        {before : 人工核实的上游续费前到期时间戳}';

    protected $description = '核对已付原单和实例交付，补录缺失的上游续费前期限';

    public function handle(PaidUpstreamRenewal $renewals): int
    {
        $item = ClientHostDetails::positiveId($this->argument('item'));
        $invoice = ClientHostDetails::positiveId($this->argument('invoice'));
        $host = ClientHostDetails::positiveId($this->argument('host'));
        $before = ExpiryUpstream::timestamp(ClientHostDetails::positiveId($this->argument('before')));
        if (! $item || ! $invoice || ! $host || ! $before || ! $renewals->restoreBaseline($item, $invoice, $host, $before)) {
            $this->error('未补录，请核对原账单、实例绑定、历史期限及待确认状态。');

            return self::FAILURE;
        }
        Log::notice('Restored upstream renewal baseline', compact('item', 'invoice', 'host', 'before'));
        $this->info('已补录上游续费前期限，请重试原续费任务完成核对。');

        return self::SUCCESS;
    }
}
