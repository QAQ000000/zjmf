<?php

namespace App\Services\Cart\Pages;

use App\Services\Captcha\CaptchaManager;
use App\Support\ThinkDbBridge;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

final class CheckoutPage
{
    public function data($request, $cart, $param, CartPageContext $context)
    {
        if ($request->isPost() && ($param["statuscart"] ?? "") === "checkout") {
            try {
                return Cache::lock("cart:checkout:" . hash("sha256", session()->getId()), 120)->block(10,
                    fn () => $this->pageData($request, $cart, $param, $context));
            } catch (LockTimeoutException) {
                $data = $this->pageData($request, $cart, array_replace($param, ["statuscart" => ""]), $context);
                $data["ErrorMsg"] = "订单正在处理中，请稍后重试";
                return $data;
            }
        }

        return $this->pageData($request, $cart, $param, $context);
    }

    private function pageData($request, $cart, $param, CartPageContext $context)
    {
        $Login = controller("home/Login");
        $url_param = $context->customUrl($param);
        if ($request->isPost() && $param["statuscart"] == "remove") {
            $removeProduct = $cart->removeProduct($request);
            header("location:{$context->viewModel()->domain}/cart?action=viewcart" . $url_param);
            exit;
        } elseif ($request->isPost() && $param["statuscart"] == "change") {
            $removeProduct = $cart->modifyProductQty($request);
            header("location:{$context->viewModel()->domain}/cart?action=viewcart" . $url_param);
            exit;
        } elseif ($request->isPost() && $param["statuscart"] == "removepromo") {
            $removePromoToShop = $cart->removePromoToShop($request);
            if ($removePromoToShop["status"] == 200) {
                $data["SuccessMsg"] = $removePromoToShop["msg"];
            } else {
                $data["ErrorMsg"] = $removePromoToShop["msg"];
            }
            if ($param["ajax"]) {
                echo json_encode($data);
                exit;
            }
        } elseif ($request->isPost() && $param["statuscart"] == "promo") {
            $addPromoToShop = $cart->addPromoToShop($request);
            if ($addPromoToShop["status"] == 200) {
                $data["SuccessMsg"] = $addPromoToShop["msg"];
            } else {
                $data["ErrorMsg"] = $addPromoToShop["msg"];
            }
            if ($param["ajax"]) {
                echo json_encode($data);
                exit;
            }
        } elseif ($request->isPost() && $param["statuscart"] == "checkout") {
            if (!$param["terms"]) {
                $data["ErrorMsg"] = "请勾选服务条款";
            } else {
                if (!request()->uid) {
                    if ($param["register_or_login"] == "login") {
                        if ($request->isPost()) {
                            if ($param["phone_code"]) {
                                $result = $Login->phonePassLogin();
                            } else {
                                $result = $Login->emailLogin();
                            }
                            if ($result["status"] == 200) {
                                userSetCookie($result["jwt"]);
                                $request->uid = $context->viewModel()->userinfo($result["jwt"])["uid"];
                                $cart->getShopDataPage($request);
                            } else {
                                $data["ErrorMsg"] = $result["msg"];
                            }
                        }
                    }
                    if ($param["register_or_login"] == "register") {
                        $Register = controller("home/Register");
                        if ($request->isPost()) {
                            if ($param["phone_code"]) {
                                $result = $Register->registerPhone();
                            } else {
                                $result = $Register->registerEmail();
                            }
                            if ($result["status"] == 200) {
                                userSetCookie($result["jwt"]);
                                $request->uid = $context->viewModel()->userinfo($result["jwt"])["uid"];
                                $cart->getShopDataPage($request);
                            } else {
                                $data["ErrorMsg"] = $result["msg"];
                            }
                        }
                    }
                }
                if (($result["status"] ?? null) == 200 || request()->uid) {
                    $uid = (int) $request->uid;
                    $checkoutKey = "cart:completed:" . hash("sha256", session()->getId() . "|" . $uid . "|" . $request->url() . "|" . json_encode($param));
                    $completed = Cache::get($checkoutKey);
                    if ($completed && $completed["cart"] === $this->cartFingerprint($uid)) {
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($completed["url"]));
                    }
                    if (request()->uid) {
                        $user = controller("home/user");
                        $request->uid = request()->uid;
                        $user->setSaler();
                    }
                    $settle = $cart->settle($request);
                    if ($settle["status"] == 200) {
                        $url = $context->viewModel()->domain . "/viewbilling?id=" . $settle["data"]["invoiceid"] . "&wakeup=1";
                        // Persist the destination before payment: a retry must not create or pay a second order.
                        $this->rememberCheckout($checkoutKey, $uid, $url);
                        if (($param["paymt"] ?? "") === "credit") {
                            $request->invoiceid = $settle["data"]["invoiceid"];
                            $request->use_credit = 1;
                            $request->use_credit_limit = 0;
                            $Pay = controller("home/Pay");
                            $apply_credit = $Pay->applyCredit($request);
                            if ($apply_credit["status"] == 1001) {
                            } else {
                                $data["ErrorMsg"] = $apply_credit["msg"];
                            }
                        } elseif (($param["paymt"] ?? "") === "credit_limit") {
                            $request->invoiceid = $settle["data"]["invoiceid"];
                            $request->use_credit = 0;
                            $request->use_credit_limit = 1;
                            $Pay = controller("home/Pay");
                            $apply_limit_credit = $Pay->applyCreditLimit($request);
                            if ($apply_limit_credit["status"] == 1001) {
                            } else {
                                $data["ErrorMsg"] = $apply_limit_credit["msg"];
                            }
                        }
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($url));
                    } elseif ($settle["status"] == 1001) {
                        $url = $context->viewModel()->domain . "/servicedetail?id=" . $settle["data"]["hostid"][0];
                        $this->rememberCheckout($checkoutKey, $uid, $url);
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($url));
                    } elseif ($settle["status"] == 410) {
                        $notice = e($settle["msg"]) . '<a href="/verified">去认证</a>';
                        if (!empty($settle["msg_phone"])) {
                            $notice .= '<br>' . e($settle["msg_phone"]) . '<a href="/security">去绑定</a>';
                        }
                        $data["ErrorMsg"] = new \Illuminate\Support\HtmlString($notice);
                    } elseif ($settle["status"] == 415) {
                        $data["ErrorMsg"] = new \Illuminate\Support\HtmlString(e($settle["msg"]) . '<a href="/security">去绑定</a>');
                    } else {
                        $data["ErrorMsg"] = $settle["msg"];
                    }
                }
            }
        }
        $LoginRegisterIndex = $Login->LoginRegisterIndex();
        $data["saler"] = $LoginRegisterIndex["data"]["saler"];
        $data["setsaler"] = $LoginRegisterIndex["data"]["setsaler"];
        $data["sale_setting"] = configuration("sale_setting") ? configuration("sale_setting") : 0;
        if (!request()->uid) {
            $mobileLoginVerifyPage = $Login->mobileLoginVerifyPage();
            $Oauth = controller("home/Oauth");
            $OauthListing = $Oauth->listing();
            $dataLogin["allow_login_email"] = $LoginRegisterIndex["data"]["allow_login_email"];
            $dataLogin["allow_login_phone"] = $LoginRegisterIndex["data"]["allow_login_phone"];
            $dataLogin["allow_id"] = $LoginRegisterIndex["data"]["allow_id"];
            $dataLogin += app(CaptchaManager::class)->flags(CaptchaManager::LOGIN_PURPOSES);
            $dataLogin["allow_second_verify"] = $LoginRegisterIndex["data"]["allow_second_verify"];
            $dataLogin["second_verify_action_home"] = $LoginRegisterIndex["data"]["second_verify_action_home"];
            $data["Oauth"] = $OauthListing["data"];
            $data["Login"] = $dataLogin;
            $dataRegister["allow_register_email"] = $LoginRegisterIndex["data"]["allow_register_email"];
            $dataRegister["allow_register_phone"] = $LoginRegisterIndex["data"]["allow_register_phone"];
            $dataRegister["allow_email_register_code"] = $LoginRegisterIndex["data"]["allow_email_register_code"];
            $dataRegister += app(CaptchaManager::class)->flags(["allow_register_phone_captcha", "allow_register_email_captcha"]);
            $dataRegister["fields"] = $LoginRegisterIndex["data"]["fields"];
            $dataRegister["login_register_custom_require"] = $LoginRegisterIndex["data"]["login_register_custom_require"];
            $dataRegister["login_register_custom_require_list"] = config("login_register_custom_require");
            $data["SmsCountry"] = $mobileLoginVerifyPage["data"] ?? [];
            $data["Register"] = $dataRegister;
        }
        $getShopDataPage = $cart->getShopDataPage($request);
        $data["ShopData"] = $getShopDataPage["data"];
        $data["ShopData"] = $cart->setConfToShopData($getShopDataPage["data"], $param);
        $data["Title"] = get_title_lang("title_productFun");
        $data["promocode"] = $param["promocode"] ?? "";
        $data["sale"] = think_cookie("sale_param");
        $af_model = empty($param["aff"]) ? null : \App\Support\ThinkDbBridge::name("affiliates")->where("url_identy", $param["aff"])->find();
        $data["aff"] = $af_model["uid"] ?? "";
        if (request()->uid) {
            $client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit,currency")->where("id", request()->uid)->find();
            $client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
            $client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
            $unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
            $client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
            $client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
            $data["client"] = $client;
        }
        $data["is_open_shd_credit_limit"] = configuration("shd_credit_limit");
        $context->selectTheme();
        return $data;
    }

    private function cartFingerprint(int $uid): string
    {
        return hash("sha256", (string) ThinkDbBridge::name("cart_session")->where("uid", $uid)->value("cart_data"));
    }

    private function rememberCheckout(string $key, int $uid, string $url): void
    {
        Cache::put($key, ["cart" => $this->cartFingerprint($uid), "url" => $url], now()->addMinutes(config("session.lifetime")));
    }
}
