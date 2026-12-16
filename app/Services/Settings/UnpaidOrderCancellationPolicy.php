<?php

namespace App\Services\Settings;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Applies the approved default to existing and fresh installations exactly once. */
final class UnpaidOrderCancellationPolicy
{
    public const VERSION = 'unpaid-order-cancellation-v1';
    private const HISTORY = 'configuration_policy_history';
    public const VALUES = [
        'cron_order_unpaid_time_high' => '1',
        'cron_order_unpaid_time' => '1',
        'cron_order_unpaid_action' => 'Cancelled',
    ];

    public function pendingValues(): array
    {
        return Schema::hasTable(self::HISTORY) && DB::table(self::HISTORY)->where('policy', self::VERSION)->exists()
            ? [] : self::VALUES;
    }

    public function apply(): void
    {
        if (!Schema::hasTable('configuration')) {
            return;
        }
        if (!Schema::hasTable(self::HISTORY)) {
            Schema::create(self::HISTORY, static function (Blueprint $table): void {
                $table->string('policy', 191)->primary();
                $table->text('previous_values');
                $table->text('applied_values');
                $table->unsignedInteger('applied_at');
            });
        }
        DB::transaction(function (): void {
            $previous = DB::table('configuration')->whereIn('setting', array_keys(self::VALUES))
                ->orderBy('setting')->lockForUpdate()->get()->all();
            if ($this->pendingValues() === []) {
                return;
            }
            DB::table(self::HISTORY)->insert([
                'policy' => self::VERSION,
                'previous_values' => json_encode($previous, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'applied_values' => json_encode(self::VALUES, JSON_THROW_ON_ERROR),
                'applied_at' => time(),
            ]);
            app(ConfigurationStore::class)->save(self::VALUES);
        });
    }

    public function verify(): void
    {
        $record = Schema::hasTable(self::HISTORY)
            ? DB::table(self::HISTORY)->where('policy', self::VERSION)->first() : null;
        if (!$record || json_decode($record->applied_values, true, 512, JSON_THROW_ON_ERROR) !== self::VALUES) {
            throw new RuntimeException('Unpaid order cancellation policy has not been applied.');
        }
    }
}
