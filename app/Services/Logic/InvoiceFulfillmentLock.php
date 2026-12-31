<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class InvoiceFulfillmentLock
{
    public function fulfillment(int $invoiceId, callable $operation): mixed
    {
        return $this->run([[$invoiceId, 'fulfillment']], $operation);
    }

    public function effect(int $invoiceId, callable $operation): mixed
    {
        return $this->run([[$invoiceId, 'effect']], $operation);
    }

    public function refundInvoices(array $invoiceIds, callable $operation): mixed
    {
        sort($invoiceIds, SORT_NUMERIC);
        $keys = [];
        foreach (array_unique($invoiceIds) as $id) {
            $keys[] = [(int) $id, 'fulfillment'];
            $keys[] = [(int) $id, 'effect'];
        }

        return $this->run($keys, $operation);
    }

    public function refund(int $invoiceId, callable $operation, bool $includeChildren = false): mixed
    {
        // The sender can wait on an HTTP receiver. Refunds must exclude both phases.
        return $this->fulfillment($invoiceId, function () use ($invoiceId, $operation, $includeChildren) {
            $keys = [[$invoiceId, 'effect']];
            $owner = $includeChildren ? DB::table('invoices')->where('id', $invoiceId)->where('type', 'combine')->value('uid') : null;
            if ($owner !== null) {
                $children = DB::table('invoice_items')->where('invoice_id', $invoiceId)
                    ->where('uid', $owner)->where('type', 'combine')->where('delete_time', 0)->where('rel_id', '<>', $invoiceId)
                    ->distinct()->orderBy('rel_id')->pluck('rel_id');
                foreach ($children as $childId) {
                    $keys[] = [(int) $childId, 'fulfillment'];
                    $keys[] = [(int) $childId, 'effect'];
                }
            }

            return $this->run($keys, $operation);
        });
    }

    private function run(array $keys, callable $operation): mixed
    {
        $connection = DB::connection();
        $namespace = $connection->getDatabaseName().':'.$connection->getTablePrefix();
        $isMysql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
        $pdo = $isMysql ? $connection->getPdo() : null;
        $release = [];
        try {
            foreach ($keys as [$invoiceId, $stage]) {
                $key = 'paid-invoice:'.sha1("{$namespace}:{$invoiceId}:{$stage}");
                if ($pdo === null) {
                    $lock = Cache::lock($key, 300);
                    if (!$lock->get()) {
                        throw new InvoiceFulfillmentBusy("Invoice {$invoiceId} is busy");
                    }
                    $release[] = $lock->release(...);
                    continue;
                }

                $acquire = $pdo->prepare('SELECT GET_LOCK(?, 0)');
                $acquire->execute([$key]);
                if ((int) $acquire->fetchColumn() !== 1) {
                    throw new InvoiceFulfillmentBusy("Invoice {$invoiceId} is busy");
                }
                $release[] = static function () use ($pdo, $key): void {
                    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
                };
            }

            return $operation();
        } finally {
            foreach (array_reverse($release) as $unlock) {
                try {
                    $unlock();
                } catch (\Throwable $error) {
                    report($error);
                }
            }
        }
    }
}
