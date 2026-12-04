<?php

namespace App\Services\Notifications\Batch;

final class AudienceQueries
{
    public function getSearchParams($sendMethod, $admin, $clientScope)
    {
        $clients = $this->getClientsListAsGroup($admin, $clientScope);
        $sale_list = \App\Support\ThinkDbBridge::name("user")->field("id,user_nickname")->where("is_sale", 1)->where("sale_is_use", 1)->select()->toArray();
        $client_status = config("client_status");
        $language = get_language_list();
        $country = getCountryConfig(true);
        $products = $this->showUseableProductInfo(getProductList());
        $domainstatus = config("domainstatus");
        $api_type = $this->getProductInterface();
        $data = ["send_method" => $sendMethod, "country" => $country, "clients" => $clients, "client_status" => $client_status, "products" => $products, "sale" => $sale_list, "api_type" => $api_type, "language" => $language, "domainstatus" => $domainstatus];
        return ["status" => 200, "msg" => "成功", "data" => $data];
    }

    private function getProductInterface()
    {
        $server_interface = \App\Support\ThinkDbBridge::name("servers")->field("id,name")->where("disabled", 0)->order("id", "desc")->select()->toArray();
        if ($server_interface) {
            foreach ($server_interface as &$item) {
                $item["id"] = "1_" . $item["id"];
                $item["type"] = "local_interface";
            }
        }
        $DCIMCloud_interface = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("id,name")->order("id", "desc")->select()->toArray();
        if ($DCIMCloud_interface) {
            foreach ($DCIMCloud_interface as &$d_item) {
                $d_item["id"] = "2_" . $d_item["id"];
                $d_item["type"] = "dcim_interface";
            }
        }
        $server["id"] = 1;
        $server["name"] = "通用接口";
        $server["child"] = $server_interface;
        $DCIMCloud["id"] = 2;
        $DCIMCloud["name"] = "魔方财务API";
        $DCIMCloud["child"] = $DCIMCloud_interface;
        return [$server, $DCIMCloud];
    }

    private function showUseableProductInfo($products = [])
    {
        $list = [];
        if ($products) {
            foreach ($products as $item) {
                $temp["id"] = $item["id"];
                $temp["name"] = $item["name"];
                if (isset($item["product"]) && $item["product"]) {
                    $temp["product"] = $this->showUseableProductInfo($item["product"]);
                }
                $list[] = $temp;
            }
        }
        return $list;
    }

    private function getClientsListAsGroup($admin, $clientScope)
    {
        $no_groups_user = \App\Support\ThinkDbBridge::name("clients")->field("id,username as name,email")->where("groupid", 0);
        if ($admin["id"] != 1 && $admin["is_sale"]) {
            $no_groups_user->whereIn("id", $clientScope);
        }
        $no_groups_user = $no_groups_user->select()->toArray();
        if ($no_groups_user) {
            foreach ($no_groups_user as &$n_item) {
                $n_item["name"] = $n_item["email"] ? $n_item["name"] . " - <" . $n_item["email"] . ">" : $n_item["name"];
            }
        }
        $no_groups_user_arr["id"] = 0;
        $no_groups_user_arr["name"] = "未分组";
        $no_groups_user_arr["client"] = $no_groups_user;
        $list["groups_user"] = [];
        $list["groups_user"][] = $no_groups_user_arr;
        $groups = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name as name")->select()->toArray();
        foreach ($groups as $k => $v) {
            $client = db("clients")->field("id,username as name,email")->where("groupid", $v["id"]);
            if ($admin["id"] != 1 && $admin["is_sale"]) {
                $client->whereIn("id", $clientScope);
            }
            $groups[$k]["client"] = $client->select()->toArray();
            foreach ($groups[$k]["client"] as &$item) {
                $item["id"] = $v["id"] . "_" . $item["id"];
                $item["name"] = $item["email"] ? $item["name"] . " - <" . $item["email"] . ">" : $item["name"];
            }
            $list["groups_user"][] = $groups[$k];
        }
        return $list;
    }

    public function searchList($params, $admin, $clientScope)
    {
        $params["send_type"] = $params["send_type"] ?? "clients";
        $clients = \App\Support\ThinkDbBridge::name("clients")->alias("c")->field("c.id ,c.username,c.phonenumber as mobile,c.email")->where(function (\think\db\Query $query) use($params) {
            if (!empty($params["client_ids"])) {
                $query->where("c.id", "in", $params["client_ids"]);
            }
            if (!empty($params["client_status"])) {
                $query->where("c.status", "in", $params["client_status"]);
            }
            if (!empty($params["sale_ids"])) {
                $query->where("c.sale_id", "in", $params["sale_ids"]);
            }
            if (!empty($params["language"])) {
                $query->where("c.language", "in", $params["language"]);
            }
            if (!empty($params["country"])) {
                $query->where("c.country", "in", $params["country"]);
            }
            if (!empty($params["reg_times"])) {
                if ($params["reg_times"][0] ?? 0) {
                    $start_time = strtotime("-" . $params["reg_times"][0] . " days");
                    $query->where("c.create_time", "elt", $start_time);
                }
                if ($params["reg_times"][1] ?? 0) {
                    $end_time = strtotime("-" . $params["reg_times"][1] . " days");
                    $query->where("c.create_time", "egt", $end_time);
                }
            }
            if (!empty($params["is_bind_phone"]) && count($params["is_bind_phone"]) != 2) {
                if (count($params["is_bind_phone"]) != 2) {
                    if ($params["is_bind_phone"][0] == 1) {
                        $query->where("c.phonenumber", "neq", "");
                    } else {
                        $query->where("c.phonenumber", "eq", "");
                    }
                }
            }
            if (!empty($params["is_bind_email"])) {
                if (count($params["is_bind_email"]) != 2) {
                    if ($params["is_bind_email"][0] == 1) {
                        $query->where("c.email", "neq", "");
                    } else {
                        $query->where("c.email", "eq", "");
                    }
                }
            }
        });
        if ($admin["id"] != 1 && $admin["is_sale"]) {
            $clients->whereIn("c.id", $clientScope);
        }
        $clients = $clients->distinct("c.id", true)->select()->toArray();
        foreach ($clients as $cc_key => $cc_client) {
            if (!empty($params["certifi_status"])) {
                if (count($params["certifi_status"]) != 2) {
                    if ($params["certifi_status"][0] == 1) {
                        if (!checkCertify($cc_client["id"])) {
                            unset($clients[$cc_key]);
                        }
                    } else {
                        if (checkCertify($cc_client["id"]) == true) {
                            unset($clients[$cc_key]);
                        }
                    }
                }
            }
        }
        $clients = array_values($clients);
        $search_user_list = [];
        if ($params["send_type"] == "clients") {
            $search_user_list = $clients;
        } elseif ($params["send_type"] == "clients_and_host") {
            $client_ids = array_column($clients, "id");
            $host = \App\Support\ThinkDbBridge::name("host")->alias("h")->field("h.id as host_id,h.uid as client_id,h.domain as host_domain,p.name as product_name,h.productid")->join("products p", "p.id = h.productid")->where(function (\think\db\Query $query) use($params) {
                if (!empty($params["product_ids"])) {
                    $query->where("h.productid", "in", $params["product_ids"]);
                }
                if (!empty($params["domainstatus"])) {
                    $query->where("h.domainstatus", "in", $params["domainstatus"]);
                }
                if (!empty($params["interface_ids"])) {
                    $query->where("p.server_group", "in", $params["interface_ids"]);
                }
            })->select()->toArray();
            if (empty($host)) {
                return ["status" => 400, "msg" => lang("没有满足条件的发送对象")];
            }
            foreach ($host as $item) {
                if (in_array($item["client_id"], $client_ids)) {
                    foreach ($clients as $client_item) {
                        if ($client_item["id"] == $item["client_id"]) {
                            $client_item = array_merge($client_item, $item);
                            $search_user_list[] = $client_item;
                        }
                    }
                }
            }
        }
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $search_user_list, "client_count" => count($search_user_list), "send_type" => $params["send_type"]];
    }

    public function checkFinalSendUser($param)
    {
        $clients = explode(",", trim($param["clients"], ","));
        $system_clients = [];
        if ($param["is_market"] == 1) {
            $system_clients = \App\Support\ThinkDbBridge::name("clients")->where("status", 1)->where("marketing_emails_opt_in", 0)->field("id")->select()->toArray();
            $system_clients = array_column($system_clients, "id");
        }
        if ($param["send_type"] == "clients_and_host") {
            $useabled_user_ids = [];
            $_clients = "";
            foreach ($clients as $k => $v) {
                $list = explode(":", $v);
                $yes = true;
                if ($param["repeat_sent"] == 0) {
                    if (in_array($list[0], $useabled_user_ids)) {
                        unset($clients[$k]);
                        $yes = false;
                    } else {
                        $useabled_user_ids[] = $list[0];
                        $yes = true;
                    }
                }
                if ($param["is_market"] == 1) {
                    if (in_array($list[0], $system_clients)) {
                        unset($clients[$k]);
                        $yes = false;
                    } else {
                        $yes = true;
                    }
                }
                if ($yes) {
                    $_clients .= $v . ",";
                }
            }
            $param["clients"] = $_clients;
        } else {
            if ($param["repeat_sent"] == 0) {
                $clients = array_unique($clients);
            }
            if ($param["is_market"] == 1) {
                $clients = array_diff($clients, $system_clients);
            }
            $param["clients"] = implode(",", $clients);
        }
        return $param;
    }
}
