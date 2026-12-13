<?php

namespace App\Services\Admin\ResourcePool;

use App\Support\ResourcePoolEndpoint;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class ResourcePoolAccount
{
    private const RESOURCE_POOL_UNAVAILABLE = "请配置有效的 HTTPS 资源池地址并重新保存账号";

    private function resourceAccount(): ?array
    {
        $endpoint = ResourcePoolEndpoint::configured();
        if ($endpoint === null) {
            return null;
        }

        return ThinkDbBridge::name("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)
            ->where("hostname", $endpoint)->order("id", "desc")->find();
    }

    public function requireResourceAccount(): array
    {
        $api = $this->resourceAccount();
        if ($api === null) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                "status" => 400, "msg" => self::RESOURCE_POOL_UNAVAILABLE,
            ]));
        }

        return $api;
    }

    public function currentAccount()
    {
        $info = ThinkDbBridge::name("zjmf_finance_api")->field("id,username,password,ticket_open")->where("is_resource", 1)->where("is_using", 1)->order("id", "desc")->find();
        if (!empty($info["password"])) {
            $info["password"] = aesPasswordDecode($info["password"]);
        }
        $data = ["info" => $info ?: []];
        return jsonrule(["status" => 200, "msg" => "请求成功", "data" => $data]);
    }

    public function saveAccount(array $param)
    {
        $endpoint = ResourcePoolEndpoint::configured();
        if ($endpoint === null) {
            return jsonrule(["status" => 400, "msg" => self::RESOURCE_POOL_UNAVAILABLE]);
        }

        $username = $param["username"] ?? null;
        $password = $param["password"] ?? null;
        if (!is_string($username) || trim($username) === "" || !is_string($password) || $password === "") {
            return jsonrule(["status" => 400, "msg" => "账号或密钥不能为空"]);
        }

        $username = trim($username);
        $data = ["hostname" => $endpoint, "username" => $username, "password" => aesPasswordEncode($password), "name" => "资源池", "is_using" => 1];
        try {
            ThinkDbBridge::transaction(function () use ($username, $data): void {
                $api = ThinkDbBridge::name("zjmf_finance_api")->where("is_resource", 1)->where("username", $username)->lock()->find();
                ThinkDbBridge::name("zjmf_finance_api")->where("is_resource", 1)->update(["is_using" => 0]);
                if (!$api) {
                    ThinkDbBridge::name("zjmf_finance_api")->insert($data + [
                        "create_time" => time(), "type" => "zjmf_api", "is_resource" => 1, "ticket_open" => 0, "status" => 0,
                    ]);
                    return;
                }
                if ($api["hostname"] !== $data["hostname"] || $api["password"] !== $data["password"]) {
                    $data["status"] = 0;
                }
                Cache::forget("zjmf_finance_jwt_" . $api["id"]);
                ThinkDbBridge::name("zjmf_finance_api")->where("id", $api["id"])->update($data);
            });
        } catch (\Throwable $error) {
            report($error);

            return jsonrule(["status" => 400, "msg" => "资源池账号保存失败"]);
        }
        return jsonrule(["status" => 200, "msg" => "请求成功"]);
    }

    public function updateTicketPreference(array $param)
    {
        $id = intval($param["id"] ?? 0);
        $exist = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->find();
        if (empty($exist)) {
            return jsonrule(["status" => 400, "msg" => "账号不存在,请先填写账号"]);
        }
        ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->update(["ticket_open" => intval($param["ticket_open"] ?? 0)]);
        return jsonrule(["status" => 200, "msg" => "请求成功"]);
    }

    public function connect()
    {
        $info = $this->resourceAccount();
        if (!$info) {
            return jsonrule(["status" => 400, "msg" => self::RESOURCE_POOL_UNAVAILABLE]);
        }

        $endpoint = $info["hostname"];
        try {
            $client = Http::asForm()->timeout(15)->withoutRedirecting();
            $login = $client->post($endpoint . "/resource_login", [
                "username" => $info["username"],
                "password" => aesPasswordDecode($info["password"]),
                "type" => "agent",
            ]);
            $jwt = $login->json("jwt");
            if (!$login->successful() || !in_array($login->json("status"), [200, "200"], true)
                || !is_string($jwt) || $jwt === "") {
                return $this->resourceConnectionFailure($login->json("msg"), "资源池登录失败");
            }

            $client->withToken($jwt);
            $catalogue = $client->get($endpoint . "/cart/all");
            $count = $catalogue->successful() && in_array($catalogue->json("status"), [200, "200"], true)
                ? filter_var($catalogue->json("data.count"), FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]])
                : false;
            $registration = $client->post($endpoint . "/resource/agentinfo", [
                "hostname" => request()->domain(), "admin_url" => adminAddress(),
            ]);
            if (!$registration->successful() || !in_array($registration->json("status"), [200, "200"], true)) {
                return $this->resourceConnectionFailure($registration->json("msg"), "资源池注册失败");
            }

            $confirmed = ThinkDbBridge::transaction(function () use ($info, $count): bool {
                $account = ThinkDbBridge::name("zjmf_finance_api")->where("id", $info["id"])
                    ->where("is_resource", 1)->where("is_using", 1)->where("hostname", $info["hostname"])
                    ->where("username", $info["username"])->where("password", $info["password"]);
                if (!$account->lock()->find()) {
                    return false;
                }
                $account->update($count === false ? ["status" => 1] : ["status" => 1, "product_num" => $count]);

                return true;
            });
            if (!$confirmed) {
                return $this->resourceConnectionFailure(null, "资源池账号已更改，请重新连接");
            }
        } catch (\Throwable $error) {
            report($error);

            return $this->resourceConnectionFailure(null, "资源池连接失败");
        }

        return jsonrule(["status" => 200, "data" => ["status" => 1, "desc" => "连接成功"]]);
    }

    private function resourceConnectionFailure(mixed $message, string $fallback)
    {
        $message = is_string($message) && $message !== "" ? $message : $fallback;

        return jsonrule(["status" => 400, "msg" => $message, "data" => ["status" => 0, "desc" => $message]]);
    }

    public function loginUrl()
    {
        $endpoint = ResourcePoolEndpoint::configured();
        if ($endpoint === null) {
            return jsonrule(["status" => 400, "msg" => self::RESOURCE_POOL_UNAVAILABLE]);
        }
        $token = Cache::get("resource_token");
        if (!is_string($token) || $token === "") {
            $token = Str::random(12);
            Cache::put("resource_token", $token, 300);
        }
        $result = ["status" => 200, "resource_url" => $endpoint . "/resource/shop/login?" . http_build_query([
            "from" => request()->domain() . "/" . adminAddress(), "token" => $token, "time" => time(),
        ])];
        return jsonrule($result);
    }
}
