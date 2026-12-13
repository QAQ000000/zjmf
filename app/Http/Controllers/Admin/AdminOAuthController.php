<?php

namespace App\Http\Controllers\Admin;

use App\Services\Security\AdminOAuth;
use App\Services\Security\AlternativeLoginFlow;
use App\Services\Security\LoginAccounts;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AdminOAuthController
{
    public function __construct(private AdminOAuth $oauth, private LoginAccounts $accounts) {}

    public function login(Request $request, string $provider): RedirectResponse
    {
        try {
            return redirect()->away($this->oauth->start($request, $provider));
        } catch (ValidationException) {
            return $this->returnTo('?oauth_error=1#/login');
        }
    }

    public function result(Request $request): JsonResponse
    {
        $session = $request->session();
        $stored = $session->pull('admin_oauth_result');
        $result = is_array($stored) && $stored['expires'] > time() && hash_equals($stored['session_id'], $session->getId())
            ? $stored['response'] : null;

        return response()->json($result ?? ['status' => 400, 'msg' => '验证失败或已过期，请重试'])
            ->header('Cache-Control', 'no-store');
    }

    public function bindings(Request $request): JsonResponse
    {
        $adminId = (int) $request->attributes->get('admin_id');
        try {
            $this->accounts->find('admin', $adminId);

            return response()->json(['status' => 200, 'data' => $this->oauth->providers($adminId)]);
        } catch (ValidationException $error) {
            return $this->error($error);
        }
    }

    public function bind(Request $request, string $provider): JsonResponse
    {
        try {
            $admin = $this->confirmPassword($request);

            return response()->json(['status' => 200, 'data' => ['url' => $this->oauth->start($request, $provider, $admin)]]);
        } catch (ValidationException $error) {
            return $this->error($error);
        }
    }

    public function unbind(Request $request, string $provider): JsonResponse
    {
        try {
            $admin = $this->confirmPassword($request);
            $this->oauth->unbind((int) $admin['id'], $provider);

            return response()->json(['status' => 200]);
        } catch (ValidationException $error) {
            return $this->error($error);
        }
    }

    public function callback(Request $request, string $provider, string $state): RedirectResponse
    {
        try {
            $result = $this->oauth->consume($request, $provider, $state);
            if ($result['bound'] ?? false) {
                return $this->returnTo('?oauth_status=bound#/edit-person');
            }
            $request->session()->put('admin_oauth_result', [
                'response' => $result, 'expires' => time() + 300, 'session_id' => $request->session()->getId(),
            ]);

            return $this->returnTo('?oauth_result=1#/login');
        } catch (ValidationException|HttpClientException|LockTimeoutException) {
            return $this->returnTo($request->session()->has('ADMIN_ID')
                ? '?oauth_status=error#/edit-person' : '?oauth_error=1#/login');
        }
    }

    private function confirmPassword(Request $request): array
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:4096']]);
        $adminId = (int) $request->attributes->get('admin_id');
        $admin = $this->accounts->find('admin', $adminId);
        $flow = app(AlternativeLoginFlow::class);
        $identifier = 'manage:'.$adminId;
        $flow->check('admin', $identifier);
        try {
            $this->accounts->password('admin', $admin, $data['password']);
        } catch (ValidationException $error) {
            $flow->failed('admin', $identifier);
            throw $error;
        }

        return $admin;
    }

    private function returnTo(string $suffix): RedirectResponse
    {
        $path = '/'.trim((string) config('zjmf.admin_prefix', 'admin'), '/').'/'.$suffix;

        return redirect($path)->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    private function error(ValidationException $error): JsonResponse
    {
        return response()->json(['status' => 400, 'msg' => $error->validator->errors()->first()]);
    }
}
