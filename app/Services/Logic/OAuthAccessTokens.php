<?php

namespace App\Services\Logic;

use App\Http\Middleware\Check;
use App\Support\ClientJwt;
use app\home\model\ClientsModel;
use think\facade\Cache;

final class OAuthAccessTokens
{
	public const CLIENT_FIELDS = "id,username,phonenumber,email,credit,password,status";

	public function issueForSession(string $jwt): ?string
	{
		$client = $this->activeSessionClient($jwt);
		if ($client === null) {
			return null;
		}
		$token = md5($jwt);
		$this->storeAccessToken($token, $client, true);
		return $token;
	}

	public function activeSessionClient(mixed $jwt): ?array
	{
		if (!is_string($jwt) || $jwt === "") {
			return null;
		}
		$session = app(Check::class)->checkClientToken(request()->duplicate(), $jwt);
		if (($session["status"] ?? 0) !== 1001) {
			return null;
		}
		$client = $this->activeClient((int) $session["id"]);
		if ($client === null) {
			return null;
		}
		if (is_string($session["oauth_password_fingerprint"] ?? null)) {
			return $this->matchesPassword([
				"password_fingerprint" => $session["oauth_password_fingerprint"],
			], $client) ? $client : null;
		}
		// Legacy password change markers and JWT issuance both use whole seconds.
		$passwordChanged = Cache::get("client_user_update_pass_" . $session["id"]);
		if ($passwordChanged && $session["nbf"] <= $passwordChanged) {
			return null;
		}
		return $client;
	}

	private function activeClient(int $uid): ?array
	{
		$client = (new ClientsModel())->getClientByField("id", $uid, self::CLIENT_FIELDS);
		return (int) ($client["status"] ?? 0) === 1 ? $client : null;
	}

	public function storeAccessToken(string $token, array $client, bool $sessionBased): void
	{
		Cache::set($this->accessTokenCacheKey($token), [
			"uid" => (int) $client["id"],
			"password_fingerprint" => $this->passwordFingerprint($client),
			"session_based" => $sessionBased,
		], 3600);
	}

	public function accessTokenClient(string $token): ?array
	{
		$grant = Cache::get($this->accessTokenCacheKey($token));
		if (($grant["session_based"] ?? null) === false) {
			$client = $this->activeClient((int) ($grant["uid"] ?? 0));
			return $client !== null && $this->matchesPassword($grant, $client)
				? $client + ["session_based" => false]
				: null;
		}
		$jwt = userGetCookie();
		if (!is_string($jwt) || $jwt === "" || !hash_equals(md5($jwt), $token)) {
			return null;
		}
		$client = $this->activeSessionClient($jwt);
		if ($client === null) {
			return null;
		}
		if (is_array($grant)) {
			if ((int) $client["id"] !== ($grant["uid"] ?? null) || !$this->matchesPassword($grant, $client)) {
				return null;
			}
		} else {
			// Legacy browser grants remain bound to the original JWT cookie.
			$grant = $grant ?: Cache::get("access_token");
			if (!is_string($grant) || !hash_equals($grant, $token)) {
				return null;
			}
		}
		return $client + ["session_based" => true];
	}

	public function passwordFingerprint(array $client): string
	{
		return ClientJwt::oauthPasswordFingerprint($client["password"]);
	}

	public function matchesPassword(array $grant, array $client): bool
	{
		$fingerprint = $grant["password_fingerprint"] ?? null;
		return is_string($fingerprint) && hash_equals($fingerprint, $this->passwordFingerprint($client));
	}

	private function accessTokenCacheKey(string $token): string
	{
		return "oauth_access_token_" . strtolower($token);
	}
}
