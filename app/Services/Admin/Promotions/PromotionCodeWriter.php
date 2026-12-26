<?php

namespace App\Services\Admin\Promotions;

use App\Support\ThinkDbBridge;

final class PromotionCodeWriter
{
    public function create(array $params)
    {
        $rule = ["code" => "require", "type" => "in:percent,fixed,override,free", "value" => "float", "recurfor" => "number", "start_time" => "number", "expiration_time" => "number"];
        $msg = ["code.require" => lang("PROMO_CODE_REQUIRE"), "type.in" => lang("PROMO_CODE_TYPE_ERROR"), "value.float" => lang("PROMO_CODE_VALUE_ERROR"), "recurfor.number" => lang("PROMO_CODE_CYCLE_TIMES_ERROR"), "start_time.number" => lang("PROMO_CODE_START_TIME_FORMAT_ERROR"), "expiration_time.number" => lang("PROMO_CODE_EXPIRE_TIME_FORMAT_ERROR")];
        $validate = new \think\Validate($rule, $msg);
        $validate_result = $validate->check($params);
        if (!$validate_result) {
            return jsonrule(["status" => 406, "msg" => $validate->getError()]);
        }
        $data = [];
        $code_exist = ThinkDbBridge::name("promo_code")->where("code", $params["code"])->find();
        if (!empty($code_exist)) {
            $result["status"] = 406;
            $result["msg"] = lang("PROMO_CODE_ALLREADY_EXIST");
            return jsonrule($result);
        }
        if (isset($params["cycles"]) && !empty($params["cycles"]) && is_array($params["cycles"])) {
            $cycles = array_filter($params["cycles"], function ($x) {
                return in_array($x, array_keys(config("coupon_cycle_promo")));
            });
            $data["cycles"] = implode(",", $cycles);
        } else {
            $data["cycles"] = "";
        }
        if (!empty($params["appliesto"]) && is_array($params["appliesto"])) {
            $params["appliesto"] = array_filter($params["appliesto"], function ($x) {
                return is_numeric($x) && $x > 0;
            });
            if (!empty($params["appliesto"])) {
                $appliesto = ThinkDbBridge::name("products")->field("id")->whereIn("id", $params["appliesto"])->select()->toArray();
                $params["appliesto"] = array_column($appliesto, "id") ?: [];
            }
        } else {
            $params["appliesto"] = [];
        }
        if (!empty($params["requires"]) && is_array($params["requires"])) {
            $params["requires"] = array_filter($params["requires"], function ($x) {
                return is_numeric($x) && $x > 0;
            });
            if (!empty($params["requires"])) {
                $requires = ThinkDbBridge::name("products")->field("id")->whereIn("id", $params["requires"])->select()->toArray();
                $params["requires"] = array_column($requires, "id") ?: [];
            }
        } else {
            $params["requires"] = [];
        }
        $data["code"] = $params["code"];
        $data["start_time"] = intval($params["start_time"] ?? 0);
        $data["expiration_time"] = intval($params["expiration_time"] ?? 0);
        $data["appliesto"] = implode(",", $params["appliesto"]);
        $data["requires"] = implode(",", $params["requires"]);
        $data["type"] = !empty($params["type"]) ? $params["type"] : "percent";
        $data["value"] = $params["value"] ?? "";
        $data["recurring"] = !empty($params["recurring"]) ? 1 : 0;
        $data["recurfor"] = !empty($params["recurring"]) && !empty($params["recurfor"]) ? intval($params["recurfor"]) : 0;
        $data["requires_exist"] = !empty($params["requires_exist"]) ? 1 : 0;
        $data["max_times"] = !empty($params["max_times"]) ? intval($params["max_times"]) : 0;
        $data["lifelong"] = !empty($params["lifelong"]) ? 1 : 0;
        $data["one_time"] = !empty($params["one_time"]) ? 1 : 0;
        $data["only_new_client"] = !empty($params["only_new_client"]) ? 1 : 0;
        $data["only_old_client"] = !empty($params["only_old_client"]) ? 1 : 0;
        $data["once_per_client"] = !empty($params["once_per_client"]) ? 1 : 0;
        $data["upgrades"] = !empty($params["upgrades"]) ? 1 : 0;
        $data["notes"] = ($params["notes"] ?? "") ?: "";
        $data["is_discount"] = ($params["is_discount"] ?? 0) ?: 0;
        if (!empty($data["upgrades"])) {
            $upgrades = ["upgrade_type" => "", "upgrade_value" => 0.0, "upgrade_value_type" => "percent", "upgrade_options" => []];
            if (!empty($params["upgrade_type"]) && in_array($params["upgrade_type"], ["product", "option"])) {
                $upgrades["upgrade_type"] = $params["upgrade_type"];
            }
            if (is_numeric($params["upgrade_value"] ?? null) && $params["upgrade_value"] > 0) {
                $upgrades["upgrade_value"] = $params["upgrade_value"];
            }
            if (!empty($params["upgrade_value_type"]) && in_array($params["upgrade_value_type"], ["percent", "fixed"])) {
                $upgrades["upgrade_value_type"] = $params["upgrade_value_type"];
            }
            if (!empty($params["upgrade_options"]) && is_array($params["upgrade_options"])) {
                $upgrade_options = array_filter($params["upgrade_options"], function ($x) {
                    return is_numeric($x) && $x > 0;
                });
                if (!empty($upgrade_options)) {
                    $upgrade_options = ThinkDbBridge::name("product_config_options")->field("id")->whereIn("id", $upgrade_options)->select()->toArray();
                    $upgrades["upgrade_options"] = array_column($upgrade_options, "id") ?: [];
                }
            }
            $data["upgrade_config"] = serialize($upgrades);
        }
        if ($error = $this->scope($data, $params)) {
            return jsonrule(['status' => 406, 'msg' => $error]);
        }
        $r = ThinkDbBridge::name("promo_code")->insertGetId($data);
        if ($r) {
            active_log(lang("PROMO_CODE_ADD_SUCCESS", [$data["code"], $r]));
            $result["status"] = 200;
            $result["msg"] = lang("ADD SUCCESS");
            return jsonrule($result);
        } else {
            return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
    }

    public function update(array $params)
    {
        $id = intval($params["id"] ?? 0);
        if (!$id) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $rule = ["code" => "require", "type" => "in:percent,fixed,override,free", "value" => "float", "recurfor" => "number", "start_time" => "number", "expiration_time" => "number"];
        $msg = ["code.require" => lang("PROMO_CODE_REQUIRE"), "type.in" => lang("PROMO_CODE_TYPE_ERROR"), "value.float" => lang("PROMO_CODE_VALUE_ERROR"), "recurfor.number" => lang("PROMO_CODE_CYCLE_TIMES_ERROR"), "start_time.number" => lang("PROMO_CODE_START_TIME_FORMAT_ERROR"), "expiration_time.number" => lang("PROMO_CODE_EXPIRE_TIME_FORMAT_ERROR")];
        $validate = new \think\Validate($rule, $msg);
        $validate_result = $validate->check($params);
        if (!$validate_result) {
            return jsonrule(["status" => 406, "msg" => $validate->getError()]);
        }
        $data = [];
        $code_info = ThinkDbBridge::name("promo_code")->where("id", $params["id"])->find();
        if (empty($code_info)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return $result;
        }
        $code_exist = ThinkDbBridge::name("promo_code")->where("code", $params["code"])->where("id", "<>", $id)->find();
        if (!empty($code_exist)) {
            $result["status"] = 406;
            $result["msg"] = lang("PROMO_CODE_ALLREADY_EXIST");
            return jsonrule($result);
        }
        if (isset($params["cycles"]) && !empty($params["cycles"]) && is_array($params["cycles"])) {
            $cycles = array_filter($params["cycles"], function ($x) {
                return in_array($x, array_keys(config("coupon_cycle_promo")));
            });
            $data["cycles"] = implode(",", $cycles);
        } else {
            $data["cycles"] = "";
        }
        if (isset($params["appliesto"])) {
            if (!empty($params["appliesto"]) && is_array($params["appliesto"])) {
                $params["appliesto"] = array_filter($params["appliesto"], function ($x) {
                    return is_numeric($x) && $x > 0;
                });
                if (!empty($params["appliesto"])) {
                    $appliesto = ThinkDbBridge::name("products")->field("id")->whereIn("id", $params["appliesto"])->select()->toArray();
                    $params["appliesto"] = array_column($appliesto, "id") ?: [];
                }
            } else {
                $params["appliesto"] = [];
            }
        }
        if (isset($params["requires"])) {
            if (!empty($params["requires"]) && is_array($params["requires"])) {
                $params["requires"] = array_filter($params["requires"], function ($x) {
                    return is_numeric($x) && $x > 0;
                });
                if (!empty($params["requires"])) {
                    $requires = ThinkDbBridge::name("products")->field("id")->whereIn("id", $params["requires"])->select()->toArray();
                    $params["requires"] = array_column($requires, "id") ?: [];
                }
            } else {
                $params["requires"] = [];
            }
        }
        $dec = "";
        $data["code"] = $params["code"];
        if ($data["code"] != $code_info["code"]) {
            $dec .= "优惠码由“" . $code_info["code"] . "”改为“" . $data["code"] . "”，";
        }
        if (array_key_exists("value", $params)) {
            $data["value"] = $params["value"];
        }
        if (isset($data["value"]) && $data["value"] != $code_info["value"]) {
            $dec .= "价值由“" . $code_info["value"] . "”改为“" . $data["value"] . "”，";
        }
        foreach (['start_time' => '开始时间', 'expiration_time' => '失效时间'] as $field => $label) {
            if (isset($params[$field]) && $params[$field] != $code_info[$field]) {
                $data[$field] = (int) $params[$field];
                $dec .= $label.'由“'.date('Y-m-d', $code_info[$field]).'”改为“'.date('Y-m-d', $data[$field]).'”，';
            }
        }
        if (isset($params["appliesto"])) {
            $data["appliesto"] = implode(",", $params["appliesto"]);
            if ($data["appliesto"] != $code_info["appliesto"]) {
                $oldProducts = $this->productNames((string) $code_info["appliesto"]);
                $newProducts = $this->productNames($data["appliesto"]);
                $dec .= "适用的产品由“" . $oldProducts . "”改为“" . $newProducts . "”，";
            }
        }
        if (isset($params["requires"])) {
            $data["requires"] = implode(",", $params["requires"]);
            if ($data["requires"] != $code_info["requires"]) {
                $oldProducts = $this->productNames((string) $code_info["requires"]);
                $newProducts = $this->productNames($data["requires"]);
                $dec .= "需要的产品由“" . $oldProducts . "”改为“" . $newProducts . "”，";
            }
        }
        if (isset($params["requires_exist"])) {
            $data["requires_exist"] = !empty($params["requires_exist"]) ? 1 : 0;
            if ($data["requires_exist"] != $code_info["requires_exist"]) {
                if ($data["requires_exist"] == 1) {
                    $dec .= "用于账户中的产品由“关闭”改为“开启”，";
                } else {
                    $dec .= "用于账户中的产品由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["max_times"])) {
            $data["max_times"] = !empty($params["max_times"]) ? intval($params["max_times"]) : 0;
            if ($data["max_times"] != $code_info["max_times"]) {
                $dec .= "最大使用次数由“" . $code_info["max_times"] . "”改为“" . $data["max_times"] . "”，";
            }
        }
        if (isset($params["notes"])) {
            $data["notes"] = $params["notes"] ?: "";
            if ($data["notes"] != $code_info["notes"]) {
                $dec .= "管理员备注由“" . $code_info["notes"] . "”改为“" . $data["notes"] . "”，";
            }
        }
        if (isset($params["cycles"]) && $data["cycles"] !== $code_info["cycles"]) {
            $labels = config("coupon_cycle_promo");
            $oldCycles = array_intersect_key($labels, array_flip(explode(",", (string) $code_info["cycles"])));
            $newCycles = array_intersect_key($labels, array_flip(explode(",", $data["cycles"])));
            $dec .= "结算周期由“" . implode(",", $oldCycles) . "”改为“" . implode(",", $newCycles) . "”，";
        }
        if (isset($params["lifelong"])) {
            $data["lifelong"] = !empty($params["lifelong"]) ? 1 : 0;
            if ($data["lifelong"] != $code_info["lifelong"]) {
                if ($data["lifelong"] == 1) {
                    $dec .= "终身优惠由“关闭”改为“开启”，";
                } else {
                    $dec .= "终身优惠由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["one_time"])) {
            $data["one_time"] = !empty($params["one_time"]) ? 1 : 0;
            if ($data["one_time"] != $code_info["one_time"]) {
                if ($data["one_time"] == 1) {
                    $dec .= "一次性由“关闭”改为“开启”，";
                } else {
                    $dec .= "一次性由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["only_new_client"])) {
            $data["only_new_client"] = !empty($params["only_new_client"]) ? 1 : 0;
            if ($data["only_new_client"] != $code_info["only_new_client"]) {
                if ($data["only_new_client"] == 1) {
                    $dec .= "新注册用户由“关闭”改为“开启”，";
                } else {
                    $dec .= "新注册用户由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["only_old_client"])) {
            $data["only_old_client"] = !empty($params["only_old_client"]) ? 1 : 0;
            if ($data["only_old_client"] != $code_info["only_old_client"]) {
                if ($data["only_old_client"] == 1) {
                    $dec .= "现有的用户由“关闭”改为“开启”，";
                } else {
                    $dec .= "现有的用户由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["once_per_client"])) {
            $data["once_per_client"] = !empty($params["once_per_client"]) ? 1 : 0;
            if ($data["once_per_client"] != $code_info["once_per_client"]) {
                if ($data["once_per_client"] == 1) {
                    $dec .= "用户只能使用一次由“关闭”改为“开启”，";
                } else {
                    $dec .= "用户只能使用一次由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["upgrades"])) {
            $data["upgrades"] = !empty($params["upgrades"]) ? 1 : 0;
            if ($data["upgrades"] != $code_info["upgrades"]) {
                if ($data["upgrades"] == 1) {
                    $dec .= "产品升级优惠由“关闭”改为“开启”，";
                } else {
                    $dec .= "产品升级优惠由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["is_discount"])) {
            $data["is_discount"] = !empty($params["is_discount"]) ? 1 : 0;
            if ($data["is_discount"] != $code_info["is_discount"]) {
                if ($data["is_discount"] == 1) {
                    $dec .= "下单时享有客户折扣的同时，也可使用优惠码由“关闭”改为“开启”，";
                } else {
                    $dec .= "下单时享有客户折扣的同时，也可使用优惠码由“开启”改为“关闭”，";
                }
            }
        }
        if (isset($params["type"])) {
            $data["type"] = !empty($params["type"]) ? $params["type"] : "percent";
        }
        if (isset($params["value"])) {
            $data["value"] = $params["value"];
        }
        if (isset($params["recurring"])) {
            $data["recurring"] = !empty($params["recurring"]) ? 1 : 0;
        }
        if (isset($params["recurfor"])) {
            $data["recurfor"] = (!empty($data["recurring"]) || !isset($data["recurring"]) && !empty($code_info["recurring"])) && !empty($params["recurfor"]) ? intval($params["recurfor"]) : 0;
        }
        if (!empty($data["upgrades"]) || !isset($params["upgrades"]) && !empty($code_info["upgrades"])) {
            $old_upgrades = @unserialize($code_info["upgrade_config"], ["allowed_classes" => false]);
            $old_upgrades = is_array($old_upgrades) ? $old_upgrades : [];
            $upgrades = ["upgrade_type" => "", "upgrade_value" => 0.0, "upgrade_value_type" => "percent", "upgrade_options" => []];
            if (isset($params["upgrade_type"])) {
                if (!empty($params["upgrade_type"]) && in_array($params["upgrade_type"], ["product", "option"])) {
                    $upgrades["upgrade_type"] = $params["upgrade_type"];
                }
            } else {
                if (!empty($old_upgrades)) {
                    $upgrades["upgrade_type"] = $old_upgrades["upgrade_type"];
                }
            }
            if (isset($params["upgrade_value"])) {
                if (is_numeric($params["upgrade_value"]) && $params["upgrade_value"] > 0) {
                    $upgrades["upgrade_value"] = $params["upgrade_value"];
                }
            } else {
                if (!empty($old_upgrades)) {
                    $upgrades["upgrade_value"] = $old_upgrades["upgrade_value"];
                }
            }
            if (isset($params["upgrade_value_type"])) {
                if (!empty($params["upgrade_value_type"]) && in_array($params["upgrade_value_type"], ["percent", "fixed"])) {
                    $upgrades["upgrade_value_type"] = $params["upgrade_value_type"];
                }
            } else {
                if (!empty($old_upgrades)) {
                    $upgrades["upgrade_value_type"] = $old_upgrades["upgrade_value_type"];
                }
            }
            if (isset($params["upgrade_options"])) {
                if (!empty($params["upgrade_options"]) && is_array($params["upgrade_options"])) {
                    $upgrade_options = array_filter($params["upgrade_options"], function ($x) {
                        return is_numeric($x) && $x > 0;
                    });
                    if (!empty($upgrade_options)) {
                        $upgrade_options = ThinkDbBridge::name("product_config_options")->field("id")->whereIn("id", $upgrade_options)->select()->toArray();
                        $upgrades["upgrade_options"] = array_column($upgrade_options, "id") ?: [];
                    }
                }
            } else {
                if (!empty($old_upgrades)) {
                    $upgrades["upgrade_options"] = $old_upgrades["upgrade_options"];
                }
            }
            $data["upgrade_config"] = serialize($upgrades);
        } else {
            $data["upgrade_config"] = "";
        }
        if ($error = $this->scope($data, $params, $code_info)) {
            return jsonrule(['status' => 406, 'msg' => $error]);
        }
        if (isset($data['promotion_scope']) && $data['promotion_scope'] !== (int) ($code_info['promotion_scope'] ?? 5)) {
            $dec .= '修改适用场景，';
        }
        $r = ThinkDbBridge::name("promo_code")->where("id", $params["id"])->update($data);
        if ($r) {
            if (empty($dec)) {
                $dec .= "未做任何修改";
            }
            active_log(sprintf("促销优惠码修改" . $params["id"] . " " . $dec));
            unset($dec);
        }
        $result["status"] = 200;
        $result["msg"] = lang("UPDATE SUCCESS");
        return jsonrule($result);
    }

    private function productNames(string $ids): string
    {
        $ids = array_filter(explode(",", $ids), static fn ($id) => ctype_digit($id) && (int) $id > 0);
        if (!$ids) {
            return "";
        }

        return implode(",", ThinkDbBridge::name("products")->whereIn("id", $ids)->order("id")->column("name"));
    }

    private function scope(array &$data, array $params, array $old = []): ?string
    {
        if (array_key_exists('promotion_scope', $params)) {
            $scope = filter_var($params['promotion_scope'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7]]);
            if (!$scope) {
                return '请选择适用场景';
            }
            $data['promotion_scope'] = $scope;
        }
        $promo = $data + $old;
        if (!\App\Services\Pricing\PromotionUsage::allows($promo, \App\Services\Pricing\PromotionUsage::RENEW)) {
            return null;
        }
        $value = (string) $promo['value'];
        if (!in_array($promo['type'], ['percent', 'fixed'], true) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value)
            || bccomp($value, '0', 2) <= 0 || ($promo['type'] === 'percent' && bccomp($value, '100', 2) >= 0)) {
            return '续费仅支持大于零的固定减免或低于 100% 的折扣，最多两位小数';
        }
        $limit = $params['max_times'] ?? $promo['max_times'];
        if (!empty($promo['only_new_client']) || ($limit !== '' && filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false)) {
            return '续费优惠不支持仅限新用户，使用次数须为非负整数';
        }
        if (trim($promo['code']) !== $promo['code'] || mb_strlen($promo['code']) > 50) {
            return '请检查优惠码长度及首尾空格';
        }
        return null;
    }
}
