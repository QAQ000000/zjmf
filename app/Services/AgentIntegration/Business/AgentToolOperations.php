<?php

namespace App\Services\AgentIntegration\Business;

use App\Services\AgentIntegration\ManagementSchema;
use Closure;
use Illuminate\Support\Facades\DB;

final class AgentToolOperations
{
    public function run(
        object $credential,
        string $tool,
        array $arguments,
        string $ip,
        string $requestId,
        Closure $apply,
    ): array {
        $key = ['credential_id' => $credential->id, 'tool' => $tool,
            'key_hash' => hash('sha256', $arguments['idempotency_key'])];
        unset($arguments['idempotency_key']);
        $hash = hash('sha256', json_encode(self::sorted($arguments), JSON_THROW_ON_ERROR));

        return DB::transaction(static function () use ($credential, $tool, $arguments, $ip, $requestId, $apply, $key, $hash): array {
            $operations = DB::table(ManagementSchema::OPERATIONS);
            $operations->insertOrIgnore($key + ['payload_hash' => $hash, 'created_at' => time()]);
            $operation = $operations->where($key)->lockForUpdate()->sole(['id', 'payload_hash', 'result']);
            if (!hash_equals($operation->payload_hash, $hash)) {
                throw new ToolFailure('idempotency_conflict', '此幂等键已用于不同的操作参数。');
            }

            $replayed = $operation->result !== null;
            if ($replayed) {
                $data = json_decode($operation->result, true, flags: JSON_THROW_ON_ERROR);
            } else {
                $data = $apply($arguments);
                DB::table(ManagementSchema::OPERATIONS)->where('id', $operation->id)
                    ->update(['result' => json_encode($data, JSON_THROW_ON_ERROR)]);
            }

            AgentToolAudit::record($credential, $tool, $arguments, $ip, $requestId,
                $replayed ? 'replayed' : 'success', $data);

            return $data + ['replayed' => $replayed];
        }, 3);
    }

    private static function sorted(array $map): array
    {
        if (!array_is_list($map)) {
            ksort($map, SORT_STRING);
        }

        return array_map(static fn (mixed $value): mixed => is_array($value) ? self::sorted($value) : $value, $map);
    }
}
