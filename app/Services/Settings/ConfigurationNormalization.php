<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use RuntimeException;

final class ConfigurationNormalization
{
    public function preview(): array
    {
        return ['duplicate_keys' => DB::table('configuration')->select('setting')->groupBy('setting')
            ->havingRaw('COUNT(*) > 1')->get()->count(),
            'oversized_keys' => DB::table('configuration')->whereRaw('CHAR_LENGTH(setting) > 191')->count()];
    }

    public function apply(): array
    {
        $before = DB::table('configuration')->get()->map(static fn ($row): array => (array) $row)->all();
        $snapshot = array_column($before, 'value', 'setting');
        $effective = getConfig(array_keys($snapshot));
        $batch = (string) \Illuminate\Support\Str::uuid();
        if (!Schema::hasTable('configuration_duplicate_rows')) {
            Schema::create('configuration_duplicate_rows', static function (Blueprint $table): void {
                $table->id();
                $table->string('batch_id', 36)->index();
                $table->longText('row_data');
                $table->unsignedInteger('normalized_at');
            });
        }
        return DB::transaction(function () use ($effective, $batch, $before): array {
            $locked = DB::table('configuration')->lockForUpdate()->get();
            if ($locked->map(static fn ($row): array => (array) $row)->all() !== $before) {
                throw new RuntimeException('Configuration changed after its snapshot; pause all writers and retry.');
            }
            if (DB::table('configuration')->select('setting')->groupBy('setting')
                ->havingRaw('COUNT(DISTINCT BINARY setting) > 1')->exists()) {
                throw new RuntimeException('Configuration contains collation-equivalent keys; resolve their names before migration.');
            }
            $groups = $locked->groupBy('setting');
            $changed = 0;
            foreach ($groups as $setting => $rows) {
                if ($rows->count() < 2) {
                    continue;
                }
                if (!array_key_exists($setting, $effective)) {
                    throw new RuntimeException('Configuration changed after its effective snapshot; retry during maintenance.');
                }
                $canonical = $rows->last(static fn ($row) => $row->value === $effective[$setting]);
                if (!$canonical) {
                    throw new RuntimeException('Effective configuration does not match stored rows; no changes applied.');
                }
                foreach ($rows as $row) {
                    DB::table('configuration_duplicate_rows')->insert([
                        'batch_id' => $batch, 'row_data' => json_encode((array) $row, JSON_THROW_ON_ERROR), 'normalized_at' => time(),
                    ]);
                }
                DB::table('configuration')->where('setting', $setting)->delete();
                DB::table('configuration')->insert((array) $canonical);
                $changed++;
            }
            // Case/accent-equivalent keys need an explicit resolution instead of picking a spelling.
            if ($this->preview()['duplicate_keys'] !== 0) {
                throw new RuntimeException('Configuration contains collation-equivalent keys; resolve their names before migration.');
            }
            return ['batch_id' => $batch, 'normalized_keys' => $changed];
        });
    }
}
