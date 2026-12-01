<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\LoginController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LoginResponseCompatibilityTest extends TestCase
{
    public function test_template_login_captcha_error_can_be_read_as_an_array(): void
    {
        define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->prepareCaptchaLogin();

        $result = (new LoginController())->emailLogin();
        $this->assertIsArray($result);
        $this->assertSame(400, $result['status']);
        $this->assertSame('图形验证码有误', $result['msg']);
        $this->assertTrue($result['require_captcha']);
    }

    public function test_api_login_captcha_error_remains_a_json_response(): void
    {
        $this->prepareCaptchaLogin();

        $result = (new LoginController())->emailLogin();
        $this->assertInstanceOf(JsonResponse::class, $result);
        $this->assertSame(['status' => 400, 'msg' => '图形验证码有误', 'require_captcha' => true], $result->getData(true));
    }

    public function test_explicit_non_template_json_keeps_http_status_and_headers(): void
    {
        define('VIEW_TEMPLATE_RETURN_ARRAY', false);
        $result = json(['status' => 400], 422, ['X-Response-Test' => 'json']);

        $this->assertInstanceOf(JsonResponse::class, $result);
        $this->assertSame(422, $result->getStatusCode());
        $this->assertSame('json', $result->headers->get('X-Response-Test'));
        $this->assertSame(['status' => 400], $result->getData(true));
    }

    private function prepareCaptchaLogin(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        foreach (['allow_login_email', 'allow_login_email_captcha', 'is_captcha'] as $setting) {
            DB::table('configuration')->insert(['setting' => $setting, 'value' => '1']);
        }
        $this->app->instance('request', Request::create('/login', 'POST', [
            'email' => 'template-test@example.invalid',
            'password' => 'test-only-password',
            'captcha' => '',
            'code' => '',
            'code_type' => '',
        ]));
    }
}
