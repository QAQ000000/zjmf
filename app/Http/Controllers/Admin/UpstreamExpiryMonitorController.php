<?php

namespace App\Http\Controllers\Admin;

use App\Services\Upstream\AdminAlertContact;
use App\Services\Upstream\ExpiryAlerts;
use App\Services\Upstream\ExpiryMonitor;
use App\Services\Upstream\ExpiryMonitorSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class UpstreamExpiryMonitorController extends AdminBaseController
{
    private const LOG_HOST_PREVIEW = 10;
    private const LOG_SUMMARY_PREVIEW = 240;

    public function config(ExpiryMonitorSettings $settings)
    {
        $admins = ExpiryAlerts::admins()->orderBy('id')->get([
            'id', 'user_login', 'user_nickname', 'user_email', ...AdminAlertContact::FIELDS,
        ])->map(static fn ($admin): array => array_intersect_key((array) $admin, array_flip(['id', 'user_login', 'user_nickname']))
            + AdminAlertContact::summary((array) $admin));
        $last = $settings->lastRun();
        $suppliers = DB::table('zjmf_finance_api')
            ->where(fn (Builder $query) => $query->where('type', '<>', 'manual')->orWhere('is_resource', 1))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'type', 'is_resource'])
            ->map(static fn ($supplier) => [
                'id' => $supplier->id, 'name' => $supplier->name,
                'type' => $supplier->is_resource ? 'resource' : $supplier->type,
            ]);

        return jsonrule(['status' => 200, 'data' => [
            'config' => $settings->rules() + ['last_run_at' => $last['last_run_at'] ?? 0],
            'admins' => $admins,
            'sms_templates' => ExpiryAlerts::smsTemplates()->orderBy('id')->get(['id', 'title', 'range_type', 'sms_operator']),
            'suppliers' => $suppliers,
            'host_status_options' => $this->hostStatusOptions(),
            'last_run' => $last,
        ]]);
    }

    public function saveConfig(Request $request, ExpiryMonitorSettings $settings)
    {
        $validator = Validator::make($request->all(), [
            'enabled' => ['sometimes', 'required', 'boolean'],
            'frequency' => ['sometimes', 'required', Rule::in(['hourly', 'daily'])],
            'diff_days' => ['sometimes', 'required', 'integer', 'min:0'],
            'direction' => ['sometimes', 'required', Rule::in(['both', ...ExpiryMonitorSettings::DIRECTIONS])],
            'max_alerts' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967295'],
            'host_statuses' => ['sometimes', 'required', 'array', 'list'],
            'host_statuses.*' => ['required', 'string', 'distinct', Rule::in(array_column($this->hostStatusOptions(), 'value'))],
            'admin_ids' => ['sometimes', 'array', 'list'],
            'admin_ids.*' => ['required', 'integer', 'min:1', 'distinct', Rule::exists('user', 'id')->where(fn (Builder $query) =>
                $query->where('user_type', 1)->where('user_status', 1))],
            'channels' => ['sometimes', 'array', 'list'],
            'channels.*' => ['required', 'string', 'distinct', Rule::in(ExpiryMonitorSettings::CHANNELS)],
            'sms_template_id' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);
        return $this->validated($validator, function (array $data) use ($settings) {
            foreach (['enabled', 'diff_days', 'max_alerts', 'sms_template_id'] as $key) {
                if (isset($data[$key])) {
                    $data[$key] = (int) $data[$key];
                }
            }
            $template = $data['sms_template_id'] ?? 0;
            if ($template > 0 && !ExpiryAlerts::smsTemplates()->where('id', $template)->exists()) {
                return jsonrule(['status' => 400, 'msg' => '请选择已审核通过的短信模板']);
            }
            if (isset($data['admin_ids'])) {
                $data['admin_ids'] = array_map('intval', $data['admin_ids']);
            }

            return jsonrule(['status' => 200, 'data' => $settings->save($data)]);
        });
    }

    public function listing(Request $request)
    {
        $columns = ['host_id', 'local_nextduedate', 'upstream_nextduedate', 'diff_seconds', 'diff_days', 'status', 'direction',
            'supplier_id', 'last_checked_at', 'last_alert_at', 'alert_count'];
        $validator = Validator::make($request->query(), $this->paginationRules($columns) + [
            'status' => ['sometimes', 'required', 'string', Rule::in(['normal', 'mismatch', 'error', 'out_of_scope'])],
            'direction' => ['sometimes', 'required', 'string', Rule::in([...ExpiryMonitorSettings::DIRECTIONS, 'normal', 'error'])],
            'supplier_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'keyword' => ['sometimes', 'string', 'max:255'],
        ]);

        return $this->validated($validator, function (array $data) {
            $query = DB::table('upstream_expiry_monitors as m')->leftJoin('host as h', 'h.id', '=', 'm.host_id')
                ->leftJoin('products as p', 'p.id', '=', 'm.product_id')
                ->leftJoin('clients as c', 'c.id', '=', 'm.uid')
                ->leftJoin('zjmf_finance_api as s', 's.id', '=', 'm.supplier_id')
                ->select('m.*', 'h.domain', 'h.dedicatedip', 'h.assignedips', 'p.name as product_name', 'c.username', 's.name as supplier_name');
            foreach (['status', 'direction', 'supplier_id'] as $field) {
                if (isset($data[$field])) {
                    $query->where('m.'.$field, $data[$field]);
                }
            }
            if (($keyword = trim($data['keyword'] ?? '')) !== '') {
                $query->where(function (Builder $search) use ($keyword): void {
                    foreach (['h.domain', 'h.dedicatedip', 'h.assignedips', 'p.name', 'c.username'] as $column) {
                        $search->orWhere($column, 'like', '%'.$keyword.'%');
                    }
                });
            }
            $order = $data['order'] ?? 'last_checked_at';
            $query->orderBy('m.'.$order, strtolower($data['sort'] ?? 'desc'));
            if ($order !== 'host_id') {
                $query->orderByDesc('m.host_id');
            }

            return $this->paginated($query, $data);
        });
    }

    public function run(ExpiryMonitor $monitor)
    {
        $result = $monitor->run(manual: true);

        return $result['state'] === 'busy'
            ? jsonrule(['status' => 409, 'msg' => '已有到期巡检正在运行', 'data' => $result])
            : jsonrule(['status' => 200, 'data' => $result]);
    }

    public function logs(Request $request)
    {
        $validator = Validator::make($request->query(), $this->paginationRules(['id', 'created_at', 'host_count']) + [
            'id' => ['sometimes', 'required', 'integer', 'min:1'],
            'admin_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'channel' => ['sometimes', 'required', Rule::in(ExpiryMonitorSettings::CHANNELS)],
            'status' => ['sometimes', 'required', Rule::in(['sent', 'failed', 'skipped'])],
        ]);

        return $this->validated($validator, function (array $data) {
            $query = DB::table('upstream_expiry_alert_logs');
            if (isset($data['id'])) {
                $row = $query->find($data['id'], ['id', 'host_count', 'host_ids', 'summary', 'error_message']);
                if ($row === null) {
                    return jsonrule(['status' => 404, 'msg' => '告警日志不存在']);
                }
                $row->host_ids = json_decode($row->host_ids, true, flags: JSON_THROW_ON_ERROR);

                return jsonrule(['status' => 200, 'data' => $row]);
            }
            $query->select('id', 'batch_id', 'admin_id', 'channel', 'target', 'host_count', 'host_ids',
                'status', 'error_message', 'created_at')
                ->selectRaw('SUBSTR(summary, 1, ?) as summary', [self::LOG_SUMMARY_PREVIEW + 1]);
            foreach (['admin_id', 'channel', 'status'] as $field) {
                if (isset($data[$field])) {
                    $query->where($field, $data[$field]);
                }
            }
            $order = $data['order'] ?? 'id';
            $query->orderBy($order, strtolower($data['sort'] ?? 'desc'));
            if ($order !== 'id') {
                $query->orderByDesc('id');
            }

            return $this->paginated($query, $data, static function ($row) {
                $row->host_ids = array_slice(json_decode($row->host_ids, true, flags: JSON_THROW_ON_ERROR), 0, self::LOG_HOST_PREVIEW);
                $row->summary_truncated = mb_strlen($row->summary) > self::LOG_SUMMARY_PREVIEW;
                $row->summary = mb_substr($row->summary, 0, self::LOG_SUMMARY_PREVIEW);

                return $row;
            });
        });
    }

    private function paginationRules(array $columns): array
    {
        return [
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'limit' => ['sometimes', 'required', 'integer', 'between:1,100'],
            'order' => ['sometimes', 'required', Rule::in($columns)],
            'sort' => ['sometimes', 'required', Rule::in(['asc', 'desc', 'ASC', 'DESC'])],
        ];
    }

    private function hostStatusOptions(): array
    {
        $labels = [
            'Pending' => '待开通', 'Active' => '使用中', 'Cancelled' => '已取消',
            'Fraud' => '欺诈', 'Suspended' => '已暂停',
        ];

        return collect(config('public.domainstatus', []))->except(['All', 'Deleted'])
            ->map(static fn ($label, $value) => [
                'value' => $value, 'label' => is_array($label) ? ($label['name'] ?? $labels[$value] ?? $value) : $label,
                'label_zh' => $labels[$value] ?? $value, 'label_en' => $value,
            ])->values()->all();
    }

    private function validated(\Illuminate\Contracts\Validation\Validator $validator, callable $action)
    {
        return $validator->fails()
            ? jsonrule(['status' => 400, 'msg' => $validator->errors()->first()])
            : $action($validator->validated());
    }

    private function paginated(Builder $query, array $data, ?callable $map = null)
    {
        $page = $query->paginate((int) ($data['limit'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));
        if ($map !== null) {
            $page->through($map);
        }

        return jsonrule(['status' => 200, 'data' => [
            'list' => $page->items(), 'count' => $page->total(),
            'page' => $page->currentPage(), 'limit' => $page->perPage(),
        ]]);
    }
}
