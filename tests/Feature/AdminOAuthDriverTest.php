<?php

namespace Tests\Feature;

use App\Services\Security\AdminOAuthDriver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AdminOAuthDriverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    public function test_weixin_returns_the_provider_id_without_fetching_profiles(): void
    {
        Http::preventStrayRequests()->fake([
            'https://api.weixin.qq.com/sns/oauth2/access_token?*' => Http::response(['access_token' => 'wechat-token', 'openid' => 'wechat-id']),
        ]);
        $driver = app(AdminOAuthDriver::class);
        $query = ['code' => 'single-use'];
        $this->assertSame('wechat-id', $driver->subject('weixin', 'https://example.test/oauth/callback/weixin', $query,
            ['appid' => 'app-2', 'appSecret' => 'secret']));
        Http::assertSentCount(1);
    }

    public function test_alipay_accepts_only_a_signed_response_and_sends_a_signed_request(): void
    {
        $gatewayKey = openssl_pkey_new(['private_key_bits' => 2048]);
        $appKey = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($appKey, $appPrivateKey);
        $gatewayPublicKey = openssl_pkey_get_details($gatewayKey)['key'];
        $appPublicKey = openssl_pkey_get_details($appKey)['key'];
        $response = '{"user_id":"2088000000000000","access_token":"alipay-token"}';
        openssl_sign($response, $signature, $gatewayKey, OPENSSL_ALGO_SHA256);
        $valid = true;
        Http::preventStrayRequests()->fake([
            'https://openapi.alipay.com/gateway.do' => function (Request $request) use (&$valid, $response, $signature, $appPublicKey) {
                $data = $request->data();
                $requestSignature = base64_decode($data['sign'], true);
                unset($data['sign']);
                ksort($data);
                $signed = implode('&', array_map(static fn ($key, $value) => $key.'='.$value, array_keys($data), $data));
                $this->assertSame(1, openssl_verify($signed, $requestSignature, $appPublicKey, OPENSSL_ALGO_SHA256));
                $this->assertSame('alipay.system.oauth.token', $data['method']);
                $body = $valid ? $response : str_replace('2088', '2089', $response);

                return Http::response('{"alipay_system_oauth_token_response":'.$body.',"sign":"'.base64_encode($signature).'"}');
            },
        ]);
        $driver = app(AdminOAuthDriver::class);
        $credentials = ['app_id' => 'app-1', 'app_private_key' => $appPrivateKey, 'alipay_public_key' => $gatewayPublicKey];
        $callback = 'https://example.test/oauth/callback/alipay';
        $this->assertSame('2088000000000000', $driver->subject('alipay', $callback, ['auth_code' => 'single-use'], $credentials));
        $valid = false;
        $this->assertNull($driver->subject('alipay', $callback, ['auth_code' => 'single-use'], $credentials));
    }
}
