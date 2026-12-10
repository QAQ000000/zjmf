<?php

namespace App\Http\Middleware;

use App\Services\AgentIntegration\Credentials;
use App\Services\AgentIntegration\InstallationProfiles;
use App\Services\AgentIntegration\IpAllowlist;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateAgent
{
    public const PATH = 'api/agent-mcp/v1';
    public const CREDENTIAL = 'agent_integration_credential';
    public const MAX_BODY = 131072;

    public function __construct(
        private readonly Credentials $credentials,
        private readonly InstallationProfiles $profiles,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->credentials->enabled()) {
            return $this->reject('agent_integration_disabled', 404);
        }

        $origin = $this->profiles->origin();
        if ($origin === null || strcasecmp($request->getSchemeAndHttpHost(), $origin) !== 0
            || ($request->headers->has('Origin') && strcasecmp($request->headers->get('Origin'), $origin) !== 0)) {
            return $this->reject('invalid_origin', 403);
        }

        $authorization = $request->headers->get('Authorization', '');
        $credential = preg_match('/\ABearer ([^\s,]{1,200})\z/i', $authorization, $matches)
            ? $this->credentials->authenticate($matches[1]) : null;
        if ($credential === null) {
            return $this->reject('invalid_token', 401, ['WWW-Authenticate' => 'Bearer']);
        }
        $ip = $request->ip();
        if (!is_string($ip) || !IpAllowlist::matches($ip, $credential->ips)
            || !DB::table('user')->where('id', $credential->admin_id)->where('user_type', 1)->where('user_status', 1)->exists()) {
            return $this->reject('access_denied', 403);
        }
        if ($request->isMethod('POST') && strlen($request->getContent()) > self::MAX_BODY) {
            return $this->reject('body_too_large', 413);
        }

        $request->attributes->set(self::CREDENTIAL, $credential);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function reject(string $code, int $status, array $headers = []): Response
    {
        return response()->json(['error' => $code], $status, $headers + ['Cache-Control' => 'no-store']);
    }
}
