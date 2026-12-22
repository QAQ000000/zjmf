<?php

namespace App\Services\Dcim\Physical;

use App\Services\Servers\ServerPassword;
use Illuminate\Support\Facades\DB;

final class ConnectionSettings
{
    public function __construct(private readonly DcimContext $context) {}

	public function init($server_info = [])
	{
		if (empty($server_info)) {
			$this->context->driver->error = true;
		} else {
			$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $server_info["hostname"];
			if (!empty($server_info["port"])) {
				$url .= ":" . $server_info["port"];
			}
			$this->context->driver->url = $url;
			$this->context->driver->username = $server_info["username"];
			$this->context->driver->password = ServerPassword::decode($server_info["password"]);
			$this->context->driver->error = false;
			$this->context->driver->formatAccesshash($server_info["accesshash"]);
		}
		return $this->context->driver;
	}
	public function setUrl($serverid)
	{
		if (!empty($serverid)) {
			$server_info = (array) DB::table("servers")->select("id", "hostname", "username", "password", "secure", "port", "accesshash")->where("id", $serverid)->where("server_type", "dcim")->first();
			if (empty($server_info)) {
				$this->context->driver->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->context->driver->url = $url;
				$this->context->driver->username = $server_info["username"];
				$this->context->driver->password = ServerPassword::decode($server_info["password"]);
				$this->context->driver->error = false;
				$this->context->driver->formatAccesshash($server_info["accesshash"]);
			}
		} else {
			$this->context->driver->error = true;
		}
	}
	public function setUrlByHost($hostid)
	{
		if (!empty($hostid)) {
			$server_info = (array) DB::table("host as a")->select("b.id", "b.hostname", "b.username", "b.password", "b.secure", "b.port", "b.accesshash")->leftJoin("servers as b", "a.serverid", "=", "b.id")->where("a.id", $hostid)->where("b.server_type", "dcim")->first();
			if (empty($server_info)) {
				$this->context->driver->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->context->driver->url = $url;
				$this->context->driver->username = $server_info["username"];
				$this->context->driver->password = ServerPassword::decode($server_info["password"]);
				$this->context->driver->error = false;
				$this->context->driver->formatAccesshash($server_info["accesshash"]);
			}
		} else {
			$this->context->driver->error = true;
		}
	}
	public function formatAccesshash($accesshash)
	{
		$accesshash = trim($accesshash ?? '');
		if (!empty($accesshash)) {
			$accesshash = explode(":", trim($accesshash));
			unset($accesshash[0]);
			$this->context->driver->user_prefix = trim(implode("", $accesshash));
		}
		return $this->context->driver->user_prefix;
	}
	public function testLink()
	{
		$result = $this->context->driver->post("getHouse", [], 5);
		if ($result["status"] == "error") {
			$this->context->driver->link_error_msg = $result["msg"];
			return false;
		} else {
			return true;
		}
	}
}
