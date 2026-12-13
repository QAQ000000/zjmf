<?php

namespace App\Services\Cart\Pages;

use App\Services\Billing\Home\BalancePayment;
use App\Services\Billing\Home\CreditPayment;
use App\Services\Billing\Home\HomePaymentContext;
use App\Services\Captcha\CaptchaManager;
use App\Services\Cart\Home\CartConfigurationDetails;
use App\Services\Cart\Home\CartContents;
use App\Services\Cart\Home\CartPromotions;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\HomeCheckout;
use App\Services\Clients\Home\ClientAuthentication;
use App\Services\Clients\Home\ClientRegistration;
use App\Services\Clients\Home\LoginPageData;
use App\Services\Clients\Home\OAuthProviders;
use App\Services\Clients\Home\ProfileUpdates;
use App\Support\ThinkDbBridge;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use think\Request;

final class CheckoutPage
{
    public function data(Request $request, HomeCartContext $cartContext, $param, CartPageContext $context)
    {
        if ($request->isPost() && ($param["statuscart"] ?? "") === "checkout") {
            try {
                return Cache::lock("cart:checkout:" . hash("sha256", $request->session()->getId()), 120)->block(10,
                    fn () => $this->pageData($request, $cartContext, $param, $context));
            } catch (LockTimeoutException) {
                $data = $this->pageData($request, $cartContext, array_replace($param, ["statuscart" => ""]), $context);
                $data["ErrorMsg"] = "订单正在处理中，请稍后重试";
                return $data;
            }
        }

        return $this->pageData($request, $cartContext, $param, $context);
    }

    private function pageData(Request $request, HomeCartContext $cartContext, $param, CartPageContext $context)
    {
        $url_param = $context->customUrl($param);
        $contents = app(CartContents::class, ["context" => $cartContext]);
        if ($request->isPost() && $param["statuscart"] == "remove") {
            $contents->removeProduct($request);
            header("location:{$context->viewModel()->domain}/cart?action=viewcart" . $url_param);
            exit;
        } elseif ($request->isPost() && $param["statuscart"] == "change") {
            $contents->modifyProductQty();
            header("location:{$context->viewModel()->domain}/cart?action=viewcart" . $url_param);
            exit;
        } elseif ($request->isPost() && $param["statuscart"] == "removepromo") {
            $removePromoToShop = app(CartPromotions::class, ["context" => $cartContext])->removePromoToShop($request);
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
            $addPromoToShop = app(CartPromotions::class, ["context" => $cartContext])->addPromoToShop($request);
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
                if (!$request->uid) {
                    $phoneLogin = !empty($param["phone_code"]);
                    $result = match ($param["register_or_login"] ?? "") {
                        "login" => (new ClientAuthentication($request))->loginPageAttempt($phoneLogin ? "phone" : "email"),
                        "register" => $phoneLogin ? (new ClientRegistration($request))->registerPhone() : (new ClientRegistration($request))->registerEmail(),
                        default => null,
                    };
                    if (($result["status"] ?? null) == 200) {
                        userSetCookie($result["jwt"]);
                        $request->uid = $context->viewModel()->userinfo($result["jwt"])["uid"];
                        $contents->getShopDataPage($request);
                    } elseif ($result !== null) {
                        $data["ErrorMsg"] = $result["msg"];
                    }
                }
                if (($result["status"] ?? null) == 200 || $request->uid) {
                    $uid = (int) $request->uid;
                    $checkoutKey = "cart:completed:" . hash("sha256", $request->session()->getId() . "|" . $uid . "|" . $request->url() . "|" . json_encode($param));
                    $completed = Cache::get($checkoutKey);
                    if ($completed && $completed["cart"] === $this->cartFingerprint($uid)) {
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($completed["url"]));
                    }
                    (new ProfileUpdates($request, home_system_lang()))->setSaler();
                    $settle = app(HomeCheckout::class)->settle($request, $cartContext->request);
                    if ($settle["status"] == 200) {
                        $url = $context->viewModel()->domain . "/viewbilling?id=" . $settle["data"]["invoiceid"] . "&wakeup=1";
                        // Persist the destination before payment: a retry must not create or pay a second order.
                        $this->rememberCheckout($checkoutKey, $uid, $url);
                        if (($param["paymt"] ?? "") === "credit") {
                            $payment = $request->withInput(["invoiceid" => $settle["data"]["invoiceid"], "use_credit" => 1, "use_credit_limit" => 0]);
                            (new BalancePayment(new HomePaymentContext($payment)))->applyCredit($payment);
                        } elseif (($param["paymt"] ?? "") === "credit_limit") {
                            $payment = $request->withInput(["invoiceid" => $settle["data"]["invoiceid"], "use_credit" => 0, "use_credit_limit" => 1]);
                            (new CreditPayment(new HomePaymentContext($payment)))->applyCreditLimit($payment);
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
        $loginPage = app(LoginPageData::class);
        $LoginRegisterIndex = $loginPage->settingsResult();
        $data["saler"] = $LoginRegisterIndex["data"]["saler"];
        $data["setsaler"] = $LoginRegisterIndex["data"]["setsaler"];
        $data["sale_setting"] = configuration("sale_setting") ? configuration("sale_setting") : 0;
        if (!$request->uid) {
            $mobileLoginVerifyPage = $loginPage->countriesResult();
            $dataLogin["allow_login_email"] = $LoginRegisterIndex["data"]["allow_login_email"];
            $dataLogin["allow_login_phone"] = $LoginRegisterIndex["data"]["allow_login_phone"];
            $dataLogin["allow_id"] = $LoginRegisterIndex["data"]["allow_id"];
            $dataLogin += app(CaptchaManager::class)->flags(CaptchaManager::LOGIN_PURPOSES);
            $dataLogin["allow_second_verify"] = $LoginRegisterIndex["data"]["allow_second_verify"];
            $dataLogin["second_verify_action_home"] = $LoginRegisterIndex["data"]["second_verify_action_home"];
            $data["Oauth"] = app(OAuthProviders::class)->listing(configuration("domain"));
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
        $getShopDataPage = $contents->getShopDataPage($request);
        $data["ShopData"] = $getShopDataPage["data"];
        $data["ShopData"] = app(CartConfigurationDetails::class, ["context" => $cartContext])->setConfToShopData($getShopDataPage["data"], $param);
        $data["Title"] = get_title_lang("title_productFun");
        $data["promocode"] = $param["promocode"] ?? "";
        $data["sale"] = think_cookie("sale_param");
        $af_model = empty($param["aff"]) ? null : \App\Support\ThinkDbBridge::name("affiliates")->where("url_identy", $param["aff"])->find();
        $data["aff"] = $af_model["uid"] ?? "";
        if ($request->uid) {
            $client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit,currency")->where("id", $request->uid)->find();
            $client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
            $client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $request->uid)->sum("total");
            $unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $request->uid)->sum("total");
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
