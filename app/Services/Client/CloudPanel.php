<?php

namespace App\Services\Client;

use App\Models\Host;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CloudPanel
{
    private const SECTIONS = [
        'snapshot' => ['createSnap', 'deleteSnap', 'restoreSnap', 'createBackup', 'deleteBackup', 'restoreBackup'],
        'security_groups' => ['createSecurityGroup', 'delSecurityGroup', 'createSecurityRule', 'delSecurityRule', 'linkSecurityGroup'],
        'setting' => ['mountIso', 'unmountIso', 'setBootOrder', 'exitRescue'],
        'nat_acl' => ['addNatAcl', 'delNatAcl'],
        'nat_web' => ['addNatWeb', 'delNatWeb'],
    ];

    public function show(Request $request, int $id, string $section): array
    {
        $host = $this->host($request, $id);
        if (! array_key_exists($section, self::SECTIONS)) {
            $this->invalid('不支持的云服务面板', 404);
        }
        if ($host['api_type'] !== 'normal') {
            $result = HostDriverDispatcher::remote($host, '/v1/client/hosts/'.$host['dcimid'].'/cloud/'.$section, [], 30, 'GET');
            $this->ensureCurrent($host);
            if (! HostDriverDispatcher::succeeded($result) || ! is_array($result['data'] ?? null)) {
                $this->invalid('上游未提供此云服务 JSON 面板');
            }
            $data = $this->project($section, $result['data']);
            $data['sections'] = array_values(array_intersect(array_keys(self::SECTIONS), (array) ($result['data']['sections'] ?? [])));
            $data['actions'] = array_values(array_intersect(self::SECTIONS[$section], (array) ($result['data']['actions'] ?? [])));

            return $data;
        }
        $config = app(Host::class)->getProvisionConfigOption($id)['configoptions'];
        $sections = ['security_groups', 'setting'];
        if ($this->enabled($config, 'snap_num') || $this->enabled($config, 'backup_num')) {
            array_unshift($sections, 'snapshot');
        }
        if (in_array($config['type'] ?? 'host', ['', 'host', 'lightHost'], true)) {
            foreach (['nat_acl', 'nat_web'] as $key) {
                if ($this->enabled($config, $key.'_limit')) {
                    $sections[] = $key;
                }
            }
        }
        if (! in_array($section, $sections, true)) {
            $this->invalid('此服务未开放该云服务面板', 403);
        }
        $result = $this->module()->moduleClientAreaData($id, $section, fn () => $this->current($host), 9999);
        $this->ensureCurrent($host);
        if (! HostDriverDispatcher::succeeded($result) || ! is_array($result['data'] ?? null)) {
            $this->invalid('获取云服务信息失败，请稍后重试');
        }
        $data = $this->project($section, $result['data']);
        $actions = self::SECTIONS[$section];
        if ($section === 'snapshot') {
            $data['support_snap'] = $this->enabled($config, 'snap_num') && $data['host_type'] !== 'hyperv';
            $data['support_backup'] = $this->enabled($config, 'backup_num');
            if (! $data['support_snap']) {
                $actions = array_values(array_diff($actions, ['createSnap', 'deleteSnap', 'restoreSnap']));
            }
            if (! $data['support_backup']) {
                $actions = array_values(array_diff($actions, ['createBackup', 'deleteBackup', 'restoreBackup']));
            }
        }

        return $data + ['sections' => $sections, 'actions' => $actions];
    }

    public function rules(Request $request, int $id, int $group): array
    {
        $host = $this->host($request, $id);
        $groups = $this->show($request, $id, 'security_groups');
        $this->includes($groups['list'], $group);
        if ($host['api_type'] !== 'normal') {
            $result = HostDriverDispatcher::remote($host, '/v1/client/hosts/'.$host['dcimid'].'/cloud/security-groups/'.$group.'/rules', [], 30, 'GET');
            $list = $result['data']['list'] ?? null;
        } else {
            $this->body($request, ['id' => $group, 'func' => 'showSecurityRules']);
            $result = $this->module()->showSecurityRules($id);
            $list = $result['list'] ?? null;
        }
        $this->ensureCurrent($host);
        if (! HostDriverDispatcher::succeeded($result) || ! is_array($list)) {
            $this->invalid('获取安全组规则失败');
        }

        return ['list' => $this->rows($list, ['id', 'port', 'ip', 'protocol', 'direction', 'description', 'start_port',
            'end_port', 'start_ip', 'end_ip', 'priority', 'action'])];
    }

    public function action(Request $request, int $id, string $action): array
    {
        $section = null;
        foreach (self::SECTIONS as $key => $actions) {
            if (in_array($action, $actions, true)) {
                $section = $key;
                break;
            }
        }
        if ($section === null) {
            $this->invalid('不支持的云服务动作', 404);
        }
        $host = $this->host($request, $id);
        $input = $this->validated($request, $action);

        return DB::transaction(function () use ($request, $host, $id, $action, $section, $input): array {
            DB::table('host')->where('id', $id)->lockForUpdate()->first();
            $this->ensureCurrent($host);
            $data = $this->show($request, $id, $section);
            if (! in_array($action, $data['actions'], true)) {
                $this->invalid('此服务不支持该操作', 403);
            }
            $this->authorizeResource($request, $id, $action, $input, $data);
            $this->ensureCurrent($host);
            if ($host['api_type'] !== 'normal') {
                $result = HostDriverDispatcher::remote($host, '/v1/client/hosts/'.$host['dcimid'].'/cloud/actions/'.$action, $input);
            } else {
                $this->body($request, $input + ['func' => $action]);
                $result = $this->module()->{$action}($id);
            }
            $this->ensureCurrent($host);

            return ['status' => HostDriverDispatcher::succeeded($result) ? 200 : 400,
                'msg' => HostDriverDispatcher::succeeded($result) ? '云服务操作已提交，请刷新查看结果' : '云服务操作失败，请刷新后重试'];
        });
    }

    private function authorizeResource(Request $request, int $id, string $action, array $input, array $data): void
    {
        if (in_array($action, ['createSnap', 'createBackup'], true)) {
            $this->includes($data['disk'], $input['id']);
        } elseif (in_array($action, ['deleteSnap', 'restoreSnap', 'deleteBackup', 'restoreBackup'], true)) {
            $row = $this->includes($data['list'], $input['id']);
            if (($row['type'] ?? '') !== (str_contains($action, 'Backup') ? 'backup' : 'snap')) {
                $this->invalid('快照或备份类型不匹配');
            }
        } elseif ($action === 'mountIso') {
            $this->includes($data['iso2'], $input['id']);
        } elseif ($action === 'unmountIso' && (string) $data['iso'] !== (string) $input['id']) {
            $this->invalid('此镜像未挂载到当前服务');
        } elseif (in_array($action, ['delSecurityGroup', 'linkSecurityGroup', 'createSecurityRule'], true)) {
            $this->includes($data['list'], $input['id']);
            if ($action === 'createSecurityRule' && ! in_array((string) $input['protocol'], array_map('strval', array_column($data['protocols'], 'value')), true)) {
                $this->invalid('安全组协议无效');
            }
        } elseif ($action === 'delSecurityRule') {
            $this->includes($data['list'], $input['group']);
            $this->includes($this->rules($request, $id, $input['group'])['list'], $input['id']);
        } elseif (in_array($action, ['delNatAcl', 'delNatWeb'], true)) {
            $this->includes($data['list'], $input['id']);
        }
    }

    private function validated(Request $request, string $action): array
    {
        $id = ['id' => 'required|integer|min:1'];
        $rules = match ($action) {
            'createSnap', 'createBackup' => $id + ['name' => 'required|string|max:100'],
            'deleteSnap', 'restoreSnap', 'deleteBackup', 'restoreBackup', 'mountIso', 'unmountIso', 'delSecurityGroup', 'linkSecurityGroup', 'delNatAcl', 'delNatWeb' => $id,
            'setBootOrder' => ['id' => 'required|string|max:32|regex:/^[a-zA-Z0-9_,;\\-]+$/D'],
            'createSecurityGroup' => ['name' => 'required|string|max:100', 'description' => 'sometimes|string|max:255'],
            'createSecurityRule' => $id + ['protocol' => 'required|string|max:32', 'direction' => 'required|string|max:32',
                'action' => 'required|string|max:32', 'port' => 'sometimes|string|max:100', 'ip' => 'sometimes|string|max:100',
                'description' => 'sometimes|string|max:255', 'start_port' => 'sometimes|integer|between:0,65535',
                'end_port' => 'sometimes|integer|between:0,65535', 'start_ip' => 'sometimes|string|max:100',
                'end_ip' => 'sometimes|string|max:100', 'priority' => 'sometimes|integer|between:0,1000'],
            'delSecurityRule' => $id + ['group' => 'required|integer|min:1'],
            'addNatAcl' => ['name' => 'required|string|max:100', 'ext_port' => 'sometimes|integer|between:0,65535',
                'int_port' => 'required|integer|between:1,65535', 'protocol' => 'required|integer|between:1,3'],
            'addNatWeb' => ['domain' => 'required|string|max:253|regex:/^[a-zA-Z0-9][a-zA-Z0-9.\\-]*[a-zA-Z0-9]$/D',
                'ext_port' => 'required|integer|between:1,65535', 'int_port' => 'required|integer|between:1,65535'],
            'exitRescue' => [],
        };
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->first());
        }
        $input = $validator->validated();
        if ($action === 'createSecurityGroup') {
            $input += ['description' => ''];
        }
        if ($action === 'createSecurityRule') {
            $input += ['port' => '', 'ip' => '', 'description' => '', 'start_port' => 0, 'end_port' => 0,
                'start_ip' => '', 'end_ip' => '', 'priority' => 0];
        }
        if ($action === 'addNatAcl') {
            $input += ['ext_port' => 0];
        }

        return $input;
    }

    private function project(string $section, array $data): array
    {
        $scalar = static fn ($value, $default = '') => is_scalar($value) ? $value : $default;
        if ($section === 'snapshot') {
            return ['list' => $this->rows($data['list'] ?? [], ['id', 'name', 'type', 'status', 'create_time', 'time']),
                'disk' => $this->rows($data['disk'] ?? [], ['id', 'name', 'size', 'type']),
                'support_snap' => (bool) ($data['support_snap'] ?? false), 'support_backup' => (bool) ($data['support_backup'] ?? false),
                'host_type' => $scalar($data['host_type'] ?? null, 'host'), 'snap_num' => (int) ($data['snap_num'] ?? -1), 'backup_num' => (int) ($data['backup_num'] ?? -1)];
        }
        if ($section === 'security_groups') {
            $used = $data['used'] ?? '';

            return ['list' => $this->rows($data['list'] ?? [], ['id', 'name', 'description']),
                'used' => $scalar(is_array($used) ? ($used['id'] ?? '') : $used),
                'protocols' => $this->rows($data['protocols'] ?? [], ['name', 'value', 'port']), 'host_type' => $scalar($data['host_type'] ?? null, 'host')];
        }
        if ($section === 'setting') {
            $iso = $data['iso'] ?? '';

            return ['iso' => $scalar(is_array($iso) ? ($iso['id'] ?? '') : $iso), 'iso_name' => $scalar(is_array($iso) ? ($iso['name'] ?? '') : ($data['iso_name'] ?? '')),
                'bootorder' => $scalar($data['bootorder'] ?? ''), 'iso2' => $this->rows($data['iso2'] ?? [], ['id', 'name']), 'host_type' => $scalar($data['host_type'] ?? null, 'host')];
        }

        return ['list' => $this->rows($data['list'] ?? [], $section === 'nat_acl' ? ['id', 'name', 'ext_port', 'int_port', 'protocol'] : ['id', 'domain', 'ext_port', 'int_port']),
            'nat_host_ip' => $scalar($data['nat_host_ip'] ?? '')];
    }

    private function rows(mixed $rows, array $fields): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(static fn (array $row): array => array_filter(array_intersect_key($row, array_flip($fields)),
            static fn ($value) => is_scalar($value) || $value === null), array_filter($rows, 'is_array')));
    }

    private function includes(array $rows, int|string $id): array
    {
        foreach ($rows as $row) {
            if ((string) ($row['id'] ?? '') === (string) $id) {
                return $row;
            }
        }
        $this->invalid('此资源不属于当前服务', 403);
    }

    private function host(Request $request, int $id): array
    {
        $host = ClientHostDetails::operationHost($request, $id);
        if ($host === null || $host['domainstatus'] !== 'Active' || $host['type'] !== 'dcimcloud'
            || (int) $host['dcimid'] <= 0 || ! in_array($host['api_type'], ['normal', 'zjmf_api', 'resource'], true)) {
            $this->invalid('云服务不存在或未启用', 404);
        }

        return $host;
    }

    private function current(array $host): bool
    {
        $now = HostUpstreamBinding::forHost((int) $host['id']);

        return $now && $now['domainstatus'] === 'Active' && (int) $now['uid'] === (int) $host['uid']
            && (int) $now['productid'] === (int) $host['productid'] && HostUpstreamBinding::identity($now) === HostUpstreamBinding::identity($host);
    }

    private function ensureCurrent(array $host): void
    {
        if (! $this->current($host)) {
            $this->invalid('云服务已不可用', 404);
        }
    }

    private function module(): DcimCloud
    {
        $module = app(DcimCloud::class);
        $module->is_admin = false;

        return $module;
    }

    private function enabled(array $config, string $key): bool
    {
        return is_numeric($config[$key] ?? null) && $config[$key] >= 0;
    }

    private function body(Request $request, array $body): void
    {
        $request->replace($body);
        $request->request->replace($body);
    }

    private function invalid(string $message, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['status' => $status, 'msg' => $message], $status === 400 ? 200 : $status));
    }
}
