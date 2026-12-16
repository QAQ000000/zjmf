<?php

namespace App\Services\Settings;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

final class UnpaidOrderCancellationPolicy
{
    // Reuse the original key so a site which already opted in keeps its audit record.
    public const VERSION = 'unpaid-order-cancellation-v1';
    private const HISTORY = 'configuration_policy_history';

    public function values(int $days): array
    {
        if ($days < 1) {
            throw new InvalidArgumentException('Days must be a positive integer.');
        }
        return [
            'cron_order_unpaid_time_high' => '1',
            'cron_order_unpaid_time' => (string) $days,
            'cron_order_unpaid_action' => 'Cancelled',
        ];
    }

    public function applied(): bool
    {
        return Schema::hasTable(self::HISTORY) && DB::table(self::HISTORY)->where('policy', self::VERSION)->exists();
    }

    public function ensureHistory(): void
    {
        if (!Schema::hasTable(self::HISTORY)) {
            Schema::create(self::HISTORY, static function (Blueprint $table): void {
                $table->string('policy', 191)->primary();
                $table->text('previous_values');
                $table->text('applied_values');
                $table->unsignedInteger('applied_at');
            });
        }
    }

    public function apply(int $days): bool
    {
        $values = $this->values($days);
        if (!Schema::hasTable('configuration')) {
            throw new RuntimeException('Configuration table is missing.');
        }
        $this->ensureHistory();

        return DB::transaction(function () use ($values): bool {
            $previous = DB::table('configuration')->whereIn('setting', array_keys($values))
                ->orderBy('setting')->lockForUpdate()->get()->all();
            if (DB::table(self::HISTORY)->where('policy', self::VERSION)->lockForUpdate()->exists()) {
                return false;
            }
            DB::table(self::HISTORY)->insert([
                'policy' => self::VERSION,
                'previous_values' => json_encode($previous, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'applied_values' => json_encode($values, JSON_THROW_ON_ERROR),
                'applied_at' => time(),
            ]);
            app(ConfigurationStore::class)->save($values);
            return true;
        }, 3);
    }
}
