<?php

namespace App\Http\Controllers\Admin;

use App\Services\AgentIntegration\Business\AgentTools;
use App\Services\AgentIntegration\Credentials;
use App\Services\AgentIntegration\InstallationProfiles;
use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\AgentIntegration\IpAllowlist;
use App\Services\Settings\ConfigurationStore;
use App\Support\AdminAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AgentIntegrationController extends AdminBaseController
{
    public function index(Credentials $credentials, InstallationProfiles $profiles): JsonResponse
    {
        $origin = $profiles->origin();
        $labels = ['list_clients' => '客户查询', 'list_invoices' => '账单查询', 'list_hosts' => '主机查询',
            'list_tickets' => '工单查询', 'add_ticket_note' => '添加工单内部备注'];

        return $this->respond([
            'enabled' => $credentials->enabled(),
            'tokens' => $credentials->list(),
            'admins' => $credentials->owners()->orderBy('id')->get(['id', 'user_login as name']),
            'tools' => array_map(static fn (string $id): array => ['id' => $id, 'label' => $labels[$id]], AgentTools::NAMES),
            'site_origin' => $origin,
            'installation' => $profiles->prompts($origin),
        ]);
    }

    public function toggle(Request $request, Credentials $credentials, InstallationProfiles $profiles, ConfigurationStore $settings): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        if ($enabled && $profiles->origin() === null) {
            throw ValidationException::withMessages(['enabled' => '请配置可用的 Agent 接入地址。']);
        }
        $credentials->setEnabled($enabled, $settings);

        return $this->respond(['enabled' => $enabled]);
    }

    public function store(Request $request, Credentials $credentials): JsonResponse
    {
        $values = $this->tokenValues($request, true);
        $token = $credentials->issue((int) $values['admin_id'], $values);

        return $this->respond(['token' => $token]);
    }

    public function update(int $id, Request $request, Credentials $credentials): JsonResponse
    {
        $credentials->update($id, $this->tokenValues($request));

        return $this->respond();
    }

    public function rotate(int $id, Credentials $credentials): JsonResponse
    {
        return $this->respond(['token' => $credentials->rotate($id)]);
    }

    public function revoke(int $id, Credentials $credentials): JsonResponse
    {
        $credentials->revoke($id);

        return $this->respond();
    }

    public function audit(Request $request, Credentials $credentials): JsonResponse
    {
        $values = $request->validate(['page' => ['sometimes', 'integer', 'between:1,1000000'],
            'limit' => ['sometimes', 'integer', 'between:1,100']]);

        return $this->respond($credentials->audit((int) ($values['page'] ?? 1), (int) ($values['limit'] ?? 20)));
    }

    protected function checkAccess($userId, ?string $action = null): bool
    {
        $allowed = AdminAccess::isSuperAdmin((int) $userId)
            && app(Credentials::class)->owners()->where('id', $userId)->exists();
        abort_if($allowed && !IntegrationSchema::available(), 503, '请先升级 Agent 接入数据库。');

        return $allowed;
    }

    private function tokenValues(Request $request, bool $create = false): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'admin_id' => [$create ? 'required' : 'sometimes', 'integer', 'min:1'],
            'ips' => ['required', 'array', 'list', 'max:50'],
            'ips.*' => ['bail', 'required', 'string', 'max:49', static function (string $attribute, string $value, Closure $fail): void {
                if (IpAllowlist::normalize($value) === null) {
                    $fail('请输入有效的 IP 或 CIDR。');
                }
            }],
            'tools' => ['required', 'array', 'list', 'max:'.count(AgentTools::NAMES)],
            'tools.*' => ['required', 'string', 'distinct', Rule::in(AgentTools::NAMES)],
            'expires_at' => ['required', 'string', 'max:40', 'date', 'after:now'],
        ]);
        $values['ips'] = array_values(array_unique(array_map(IpAllowlist::normalize(...), $values['ips'])));

        return $values;
    }

    private function respond(?array $data = null): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $data])->header('Cache-Control', 'no-store');
    }
}
