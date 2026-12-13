<?php

namespace App\Services\Security;

use App\Support\AdminSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AdminOAuth
{
    public const STATE_PREFIX = 'zjmf-admin-';

    private const PURPOSE = 'admin:oauth';

    public function __construct(
        private LoginPlugins $plugins,
        private LoginChallenges $challenges,
        private LoginAccounts $accounts,
        private AdminOAuthDriver $driver,
    ) {}

    public function providers(?int $adminId = null): array
    {
        if (! Schema::hasTable('admin_oauth_bindings')) {
            return [];
        }
        $names = $this->plugins->adminProviders();
        $bound = $adminId === null ? [] : DB::table('admin_oauth_bindings')
            ->where('admin_id', $adminId)->pluck('provider')->all();
        if ($names === [] && $bound === []) {
            return [];
        }
        $titles = DB::table('plugin')->where('module', 'oauth')->whereIn('name', [...$names, ...$bound])->pluck('title', 'name');
        $providers = [];
        foreach (array_unique([...$names, ...$bound]) as $provider) {
            $item = ['provider' => $provider, 'label' => $titles[$provider] ?? $provider];
            if ($adminId !== null) {
                $item['bound'] = in_array($provider, $bound, true);
                $item['enabled'] = in_array($provider, $names, true);
            }
            $providers[] = $item;
        }

        return $providers;
    }

    public function start(Request $request, string $provider, ?array $admin = null): string
    {
        if ($admin === null && $request->session()->has('ADMIN_ID')) {
            $this->challenges->invalid();
        }
        $credentials = $this->credentials($provider);
        $callback = $this->callbackUrl($provider);
        $state = $this->challenges->issue(self::PURPOSE, [
            'provider' => $provider,
            'application' => $this->application($provider, $credentials),
            'callback' => $callback,
            'session' => $request->session()->getId(),
            'admin_id' => $admin['id'] ?? null,
            'fingerprint' => $admin === null ? null : $this->accounts->fingerprint('admin', $admin),
        ]);

        return $this->driver->authorizationUrl($provider, $callback, self::STATE_PREFIX.$state, $credentials);
    }

    public function consume(Request $request, string $provider, string $state): array
    {
        if (! str_starts_with($state, self::STATE_PREFIX) || ! preg_match('/\A[a-f0-9]{64}\z/', substr($state, strlen(self::STATE_PREFIX)))) {
            $this->challenges->invalid();
        }

        return $this->challenges->consume(self::PURPOSE, substr($state, strlen(self::STATE_PREFIX)), function (array $data) use ($request, $provider): array {
            $adminId = (int) $request->session()->get('ADMIN_ID', 0);
            if (! hash_equals($data['session'], $request->session()->getId()) || $data['provider'] !== $provider
                || $adminId !== (int) $data['admin_id'] || $data['callback'] !== $this->callbackUrl($provider)) {
                $this->challenges->invalid();
            }
            if ($adminId) {
                $this->checkBindingSession($request, $adminId, $data['fingerprint']);
            }
            $credentials = $this->credentials($provider);
            $application = $this->application($provider, $credentials);
            if (! hash_equals($data['application'], $application)) {
                $this->challenges->invalid();
            }
            $subject = $this->driver->subject($provider, $data['callback'], $request->query(), $credentials);
            if ($subject === null || $subject === '' || strlen($subject) > 255
                || ! hash_equals($application, $this->application($provider, $this->credentials($provider)))) {
                $this->challenges->invalid();
            }
            $identity = ['provider' => $provider, 'application_hash' => $application, 'subject_hash' => hash('sha256', $subject)];
            if ($adminId) {
                $this->checkBindingSession($request, $adminId, $data['fingerprint']);
                $this->bind($adminId, $identity);

                return ['bound' => true];
            }
            $binding = DB::table('admin_oauth_bindings')->where($identity)->first();
            if (! $binding) {
                $this->challenges->invalid();
            }
            $account = $this->accounts->find('admin', (int) $binding->admin_id);
            $flow = app(AlternativeLoginFlow::class);
            $flow->check('admin', $account['user_login']);

            return $flow->authenticated('admin', $account, 'oauth', oauthBinding: (int) $binding->id);
        });
    }

    public function validatePending(int $adminId, int $bindingId, string $sessionId): void
    {
        $session = request()->session();
        if ($session->has('ADMIN_ID') || ! hash_equals($sessionId, $session->getId())
            || ! Schema::hasTable('admin_oauth_bindings')) {
            $this->challenges->invalid();
        }
        $binding = DB::table('admin_oauth_bindings')->where(['id' => $bindingId, 'admin_id' => $adminId])->first();
        if (! $binding || ! hash_equals($binding->application_hash, $this->application($binding->provider, $this->credentials($binding->provider)))) {
            $this->challenges->invalid();
        }
    }

    public function unbind(int $adminId, string $provider): void
    {
        if (Schema::hasTable('admin_oauth_bindings')) {
            DB::table('admin_oauth_bindings')->where(['admin_id' => $adminId, 'provider' => $provider])->delete();
        }
    }

    private function bind(int $adminId, array $identity): void
    {
        try {
            DB::table('admin_oauth_bindings')->insert($identity + ['admin_id' => $adminId]);
        } catch (UniqueConstraintViolationException) {
            if (! DB::table('admin_oauth_bindings')->where($identity + ['admin_id' => $adminId])->exists()) {
                throw ValidationException::withMessages(['provider' => '第三方账号已绑定']);
            }
        }
    }

    private function checkBindingSession(Request $request, int $adminId, string $fingerprint): void
    {
        $account = $this->accounts->find('admin', $adminId);
        if (! AdminSession::isActive($request, $adminId)
            || ! hash_equals($fingerprint, $this->accounts->fingerprint('admin', $account))) {
            $this->challenges->invalid();
        }
    }

    private function credentials(string $provider): array
    {
        $credentials = Schema::hasTable('admin_oauth_bindings') ? $this->plugins->credentials($provider) : null;
        if ($credentials === null) {
            throw ValidationException::withMessages(['provider' => '登录方式未开启']);
        }

        return $credentials;
    }

    private function application(string $provider, array $credentials): string
    {
        $key = match ($provider) {
            'alipay' => 'app_id',
            'weixin' => 'appid',
            default => 'client_id',
        };

        return hash('sha256', (string) $credentials[$key]);
    }

    private function callbackUrl(string $provider): string
    {
        $domain = rtrim((string) configuration('domain'), '/');
        $parts = parse_url($domain);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $local = app()->environment('local', 'testing') && $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        if (filter_var($domain, FILTER_VALIDATE_URL) === false || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || ($scheme !== 'https' && ! $local)) {
            throw ValidationException::withMessages(['provider' => '管理员第三方登录需要 HTTPS 站点地址']);
        }

        return $domain.'/oauth/callback/'.$provider;
    }
}
