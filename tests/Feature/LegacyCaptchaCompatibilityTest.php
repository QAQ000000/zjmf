<?php

namespace Tests\Feature;

use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\captcha\Captcha;

class LegacyCaptchaCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        $this->switchSession();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['code']);
        parent::tearDown();
    }

    public function test_legacy_configuration_can_be_read_and_overridden(): void
    {
        $captcha = new Captcha();
        $defaults = $captcha->getConfig();
        $this->assertCount(15, $defaults);
        $this->assertSame(1800, $defaults['expire']);
        $this->assertSame(5, $defaults['length']);
        $this->assertSame(25, $defaults['fontSize']);
        $this->assertSame([243, 251, 254], $defaults['bg']);
        $this->assertTrue($defaults['useCurve']);
        $this->assertTrue($defaults['useNoise']);
        $this->assertTrue($defaults['reset']);
        $this->assertTrue(isset($captcha->useZh));
        $this->assertFalse(isset($captcha->unknownOption));
        $captcha->fontSize = 18;
        $this->assertSame(18, $captcha->getConfig()['fontSize']);
        $this->assertSame(7, (new Captcha(['length' => 7]))->getConfig()['length']);
    }

    public function test_picture_honors_dimensions_background_and_character_settings(): void
    {
        $captcha = $this->plainCaptcha(['length' => 6, 'bg' => [12, 34, 56]]);
        $response = $captcha->entry('login');
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        // OpenAPI wraps the same response using the compatibility getData macro.
        $this->assertSame($response->getContent(), $response->getData());
        $this->assertSame('AAAAAA', $GLOBALS['code']);
        $image = imagecreatefromstring($response->getContent());
        $this->assertSame(240, imagesx($image));
        $this->assertSame(70, imagesy($image));
        $this->assertSame(['red' => 12, 'green' => 34, 'blue' => 56, 'alpha' => 0],
            imagecolorsforindex($image, imagecolorat($image, 0, 0)));
        $this->assertTrue($captcha->check('aaaaaa', 'login'));
    }

    public function test_zero_dimensions_are_calculated_from_length_and_font_size(): void
    {
        $image = imagecreatefromstring($this->plainCaptcha([
            'imageW' => 0, 'imageH' => 0, 'length' => 6, 'fontSize' => 20,
        ])->entry()->getContent());
        $this->assertSame(240, imagesx($image));
        $this->assertSame(50, imagesy($image));
    }

    public function test_chinese_captcha_uses_the_legacy_chinese_font_and_charset(): void
    {
        $captcha = $this->plainCaptcha(['useZh' => true, 'zhSet' => '中', 'length' => 3]);
        $response = $captcha->entry('chinese');
        $this->assertNotFalse(imagecreatefromstring($response->getContent()));
        $this->assertSame('中中中', $GLOBALS['code']);
        $this->assertTrue($captcha->check('中中中', 'chinese'));
    }

    public function test_noise_curve_and_image_background_change_the_rendered_picture(): void
    {
        mt_srand(123);
        $plain = $this->plainCaptcha()->entry()->getContent();
        foreach (['useNoise', 'useCurve', 'useImgBg'] as $setting) {
            mt_srand(123);
            $rendered = $this->plainCaptcha([$setting => true])->entry()->getContent();
            $this->assertNotSame($plain, $rendered, $setting.' must affect the image');
            $this->assertNotFalse(imagecreatefromstring($rendered));
        }
    }

    public function test_wrong_code_does_not_consume_the_challenge_and_success_resets_it(): void
    {
        $captcha = $this->plainCaptcha();
        $captcha->entry('login');
        $this->assertFalse($captcha->check('', 'login'));
        $this->assertFalse($captcha->check('wrong', 'login'));
        $this->assertTrue(captcha_check('aaa', 'login'));
        $this->assertFalse(cmf_captcha_check('AAA', 'login'));
    }

    public function test_reset_false_allows_rechecking_a_valid_code(): void
    {
        $captcha = $this->plainCaptcha(['reset' => false]);
        $captcha->entry('preview');
        $this->assertTrue($captcha->check('aaa', 'preview'));
        $this->assertTrue($captcha->check('AAA', 'preview'));
    }

    public function test_expired_codes_are_rejected(): void
    {
        $captcha = $this->plainCaptcha(['expire' => 1]);
        $captcha->entry('login');
        foreach (session()->all() as $key => $challenge) {
            if (is_array($challenge) && isset($challenge['verify_time'])) {
                $challenge['verify_time'] = time() - 2;
                session()->put($key, $challenge);
            }
        }
        $this->assertFalse($captcha->check('AAA', 'login'));
    }

    public function test_same_purpose_is_isolated_between_visitors(): void
    {
        $first = session();
        $this->plainCaptcha()->entry('allow_login_email_captcha');
        $second = $this->switchSession();
        $this->plainCaptcha(['codeSet' => 'b'])->entry('allow_login_email_captcha');
        $this->app->instance('session', $first);
        $this->assertFalse(captcha_check('BBB', 'allow_login_email_captcha'));
        $this->assertTrue(captcha_check('AAA', 'allow_login_email_captcha'));
        $this->app->instance('session', $second);
        $this->assertTrue(captcha_check('BBB', 'allow_login_email_captcha'));
    }

    public function test_refresh_and_different_purposes_keep_separate_challenges(): void
    {
        $this->plainCaptcha()->entry('login');
        $this->plainCaptcha(['codeSet' => 'b'])->entry('login');
        $this->plainCaptcha(['codeSet' => 'c'])->entry('register');
        $this->assertFalse(captcha_check('AAA', 'login'));
        $this->assertFalse(captcha_check('CCC', 'login'));
        $this->assertTrue(captcha_check('BBB', 'login'));
        $this->assertTrue(captcha_check('CCC', 'register'));
    }

    private function plainCaptcha(array $config = []): Captcha
    {
        return new Captcha(array_merge([
            'imageW' => 240, 'imageH' => 70, 'fontSize' => 20,
            'length' => 3, 'codeSet' => 'a', 'fontttf' => '1.ttf',
            'useCurve' => false, 'useNoise' => false,
        ], $config));
    }

    private function switchSession(): Store
    {
        $store = new Store('captcha-test', new ArraySessionHandler(120));
        $store->start();
        $this->app->instance('session', $store);
        $this->app->instance('session.store', $store);
        return $store;
    }
}
