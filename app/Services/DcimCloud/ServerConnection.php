<?php

namespace App\Services\DcimCloud;

use Illuminate\Support\Facades\DB;

final class ServerConnection
{
    public function __construct(private readonly CloudContext $context) {}

	public function setUrl($serverid)
	{
		if (!empty($serverid)) {
			$server_info = (array) DB::table("servers")->where("id", $serverid)
				->where("server_type", $this->context->cloud->server_type)
				->first(["id", "hostname", "username", "password", "secure", "port", "accesshash"]);
			if (empty($server_info)) {
				$this->context->cloud->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->context->cloud->serverid = $serverid;
				$this->context->cloud->url = $url;
				$this->context->cloud->username = $server_info["username"];
				$this->context->cloud->password = $this->decodePassword($server_info["password"]);
				$this->context->cloud->formatAccesshash($server_info["accesshash"]);
			}
		}
	}
	public function setUrlByHost($hostid)
	{
		if (!empty($hostid)) {
			$server_info = (array) DB::table("host as a")
				->leftJoin("servers as b", "a.serverid", "=", "b.id")
				->where("a.id", $hostid)->where("b.server_type", $this->context->cloud->server_type)
				->first(["a.dcimid", "b.id", "b.hostname", "b.username", "b.password", "b.secure", "b.port", "b.accesshash"]);
			if (empty($server_info)) {
				$this->context->cloud->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->context->cloud->serverid = $server_info["id"];
				$this->context->cloud->url = $url;
				$this->context->cloud->username = $server_info["username"];
				$this->context->cloud->password = $this->decodePassword($server_info["password"]);
				$this->context->cloud->formatAccesshash($server_info["accesshash"]);
			}
		}
		return (int) ($server_info["dcimid"] ?? 0);
	}
	public function setUrlByServer($server_info = [])
	{
		$server_info = is_array($server_info) ? $server_info : [];
		if (empty($server_info)) {
			$this->context->cloud->error = true;
		} else {
			$protocol = ($server_info["secure"] ?? 0) == 1 ? "https://" : "http://";
			$url = $protocol . ($server_info["hostname"] ?? "");
			if (!empty($server_info["port"])) {
				$url .= ":" . $server_info["port"];
			}
			$this->context->cloud->serverid = $server_info["serverid"] ?? $server_info["id"] ?? 0;
			$this->context->cloud->url = $url;
			$this->context->cloud->username = $server_info["username"] ?? "";
			$this->context->cloud->password = $this->decodePassword($server_info["password"] ?? null);
			$this->context->cloud->formatAccesshash($server_info["accesshash"] ?? "");
		}
	}
	private function decodePassword(?string $stored): string|false
	{
		return $stored === "" ? "" : $this->context->aesPasswordDecode($stored ?? "");
	}
	public function formatAccesshash($accesshash)
	{
		foreach (\App\Services\Logic\DcimCloud::accessSettings($accesshash) as $key => $value) {
			$this->context->cloud->{$key} = $value;
		}
	}
	public static function accessSettings(?string $accesshash): array
	{
		$settings = [];
		foreach (explode(PHP_EOL, (string) $accesshash) as $line) {
			$parts = explode(":", trim($line));
			if (isset($parts[1]) && $parts[0] !== "") {
				$settings[$parts[0]] = trim($parts[1]);
			}
		}
		return $settings;
	}
}
