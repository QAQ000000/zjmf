<?php

namespace App\Services\AgentIntegration;

use App\Services\Settings\ConfigurationStore;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class Credentials
{
    public const ENABLED_SETTING = 'agent_integration_enabled';

    public function enabled(): bool
    {
        return cmf_is_installed() && Schema::hasTable('configuration')
            && DB::table('configuration')->where('setting', self::ENABLED_SETTING)->value('value') === '1'
            && IntegrationSchema::available();
    }

    public function setEnabled(bool $enabled, ConfigurationStore $settings): void
    {
        $settings->save([self::ENABLED_SETTING => $enabled ? '1' : '0']);
    }

    public function authenticate(string $token): ?object
    {
        if (preg_match('/\Azjmfagt_[a-f0-9]{64}\z/', $token) !== 1) {
            return null;
        }
        $credential = DB::table('agent_credentials')->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')->where('expires_at', '>', time())->first(['id', 'admin_id', 'ips', 'tools']);
        if ($credential) {
            $credential->ips = json_decode($credential->ips, true, flags: JSON_THROW_ON_ERROR);
            $credential->tools = json_decode($credential->tools, true, flags: JSON_THROW_ON_ERROR);
        }

        return $credential;
    }

    public function list(): array
    {
        return DB::table('agent_credentials as c')->leftJoin('user as u', 'u.id', '=', 'c.admin_id')->orderByDesc('c.id')
            ->get(['c.id', 'c.name', 'c.admin_id', 'c.ips', 'c.tools', 'c.expires_at', 'c.revoked_at',
                'u.user_login as admin_name', 'u.user_type', 'u.user_status'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id, 'name' => $row->name, 'admin_id' => (int) $row->admin_id,
                'admin_name' => $row->admin_name ?? '#'.$row->admin_id,
                'admin_active' => (int) $row->user_type === 1 && (int) $row->user_status === 1,
                'ips' => json_decode($row->ips, true, flags: JSON_THROW_ON_ERROR),
                'tools' => json_decode($row->tools, true, flags: JSON_THROW_ON_ERROR),
                'expires_at' => self::isoTime($row->expires_at),
                'revoked_at' => self::isoTime($row->revoked_at),
            ])->all();
    }

    public function owners(): Builder
    {
        return DB::table('user')->where('user_type', 1)->where('user_status', 1);
    }

    public function issue(int $adminId, array $values): string
    {
        return DB::transaction(function () use ($adminId, $values): string {
            if (!$this->owners()->where('id', $adminId)->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['admin_id' => '请选择已启用的管理员。']);
            }
            $token = self::generate();
            DB::table('agent_credentials')->insert($this->storedValues($values) + [
                'admin_id' => $adminId, 'token_hash' => hash('sha256', $token), 'created_at' => time(),
            ]);

            return $token;
        });
    }

    public function update(int $id, array $values): void
    {
        DB::transaction(function () use ($id, $values): void {
            $credential = $this->editable($id)->lockForUpdate()->first(['admin_id']);
            abort_if(!$credential, 404);
            if (isset($values['admin_id']) && (int) $values['admin_id'] !== (int) $credential->admin_id) {
                throw ValidationException::withMessages(['admin_id' => '请为其他管理员创建新 Token。']);
            }
            $this->editable($id)->update($this->storedValues($values));
        });
    }

    public function rotate(int $id): string
    {
        $token = self::generate();
        $now = time();
        $updated = $this->editable($id)->where('expires_at', '>', $now)
            ->update(['token_hash' => hash('sha256', $token), 'updated_at' => $now]);
        abort_if($updated !== 1, 404, 'Token 不可轮换。');

        return $token;
    }

    public function revoke(int $id): void
    {
        $now = time();
        $this->editable($id)->update(['revoked_at' => $now, 'updated_at' => $now]);
    }

    public function audit(int $page, int $limit): array
    {
        $entries = DB::table('agent_audit')->orderByDesc('id')->paginate($limit, ['*'], 'page', $page);
        foreach ($entries as $entry) {
            $entry->created_at = self::isoTime($entry->created_at);
        }

        return ['list' => $entries->items(), 'total' => $entries->total()];
    }

    private static function isoTime(int|string|null $seconds): ?string
    {
        return $seconds === null ? null : Carbon::createFromTimestampUTC((int) $seconds)->toISOString();
    }

    private static function generate(): string
    {
        return 'zjmfagt_'.bin2hex(random_bytes(32));
    }

    private function editable(int $id): Builder
    {
        return DB::table('agent_credentials')->where('id', $id)->whereNull('revoked_at');
    }

    private function storedValues(array $values): array
    {
        return [
            'name' => $values['name'],
            'ips' => json_encode($values['ips'], JSON_THROW_ON_ERROR),
            'tools' => json_encode($values['tools'], JSON_THROW_ON_ERROR),
            'expires_at' => Carbon::parse($values['expires_at'])->timestamp,
            'updated_at' => time(),
        ];
    }
}
