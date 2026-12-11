<?php

namespace App\Services\AgentIntegration\Business;

use Illuminate\Support\Facades\DB;

final class AgentToolAudit
{
    public static function record(
        object $credential,
        string $tool,
        array $arguments,
        string $ip,
        string $requestId,
        string $outcome,
        array $result = [],
    ): void {
        $key = AgentTools::definitions()[$tool]['resource_key'];
        $resourceId = $key !== null ? ($result[$key] ?? $arguments[$key] ?? null) : null;
        DB::table('agent_audit')->insert([
            'credential_id' => $credential->id,
            'admin_id' => $credential->admin_id,
            'tool' => $tool,
            'resource_id' => is_int($resourceId) && $resourceId > 0 ? $resourceId : null,
            'ip' => $ip,
            'outcome' => $outcome,
            'request_id' => $requestId,
            'created_at' => time(),
        ]);
    }
}
