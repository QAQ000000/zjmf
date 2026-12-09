<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoginAccounts
{
    public function find(string $scope, int $id): array
    {
        app(AlternativeLoginPolicy::class)->scope($scope);
        $row = (array) DB::table($scope === 'admin' ? 'user' : 'clients')->where('id', $id)->first();
        if (! $this->active($scope, $row)) {
            throw ValidationException::withMessages(['account' => '账号不可用']);
        }

        return $row;
    }

    public function email(string $scope, string $email): ?array
    {
        app(AlternativeLoginPolicy::class)->scope($scope);
        $rows = DB::table($scope === 'admin' ? 'user' : 'clients')
            ->where($scope === 'admin' ? 'user_email' : 'email', $email)->limit(2)->get();

        return $rows->count() === 1 && $this->active($scope, (array) $rows[0]) ? (array) $rows[0] : null;
    }

    public function active(string $scope, array $account): bool
    {
        if ($scope === 'client') {
            return (int) ($account['status'] ?? 0) === 1;
        }

        return (int) ($account['user_type'] ?? 0) === 1 && (int) ($account['user_status'] ?? 0) === 1
            && ((int) $account['id'] === 1 || DB::table('role_user')->join('role', 'role.id', '=', 'role_user.role_id')
                ->where('role_user.user_id', $account['id'])->where('role.status', 1)->exists());
    }

    public function password(string $scope, array $account, mixed $password): void
    {
        if (! is_string($password) || ! cmf_compare_password($password, $account[$scope === 'admin' ? 'user_pass' : 'password'])) {
            throw ValidationException::withMessages(['password' => '当前密码错误']);
        }
    }

    public function fingerprint(string $scope, array $account): string
    {
        return hash('sha256', $account[$scope === 'admin' ? 'user_pass' : 'password'].'|'.
            $account[$scope === 'admin' ? 'user_email' : 'email']);
    }
}
