<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\UserController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class EmailChangeVerificationStateTest extends TestCase
{
    private const ORIGINAL_EMAIL = 'original-change@example.invalid';
    private const NEW_EMAIL = 'new-change@example.invalid';
    private const STATE_KEY = 'email_change_7_status';
    private array $deliveries = [];
    private bool $deliverySucceeds = true;

    protected function setUp(): void
    {
        Mockery::mock('overload:app\\common\\logic\\Email')
            ->shouldReceive('sendEmailCode')->andReturnUsing(function ($email, $code): bool {
                $this->deliveries[] = compact('email', 'code');
                return $this->deliverySucceeds;
            });
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'shd_allow_email_send', 'value' => '1'],
            ['setting' => 'is_captcha', 'value' => '0'],
            ['setting' => 'allow_email_bind_captcha', 'value' => '0'],
        ]);
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id');
            $table->string('email');
        });
        DB::table('clients')->insert(['id' => 7, 'email' => self::ORIGINAL_EMAIL]);
    }

    public function test_failed_email_delivery_does_not_issue_a_code(): void
    {
        $this->deliverySucceeds = false;
        $result = $this->invoke('change_email', ['type' => 1, 'email' => self::ORIGINAL_EMAIL]);
        $this->assertSame(400, $result['status']);
        $this->assertCount(1, $this->deliveries);
        $this->assertFalse(Cache::has('ori_email_'.self::ORIGINAL_EMAIL));
    }

    public function test_unverified_original_email_cannot_start_new_email_verification(): void
    {
        $result = $this->invoke('change_email', ['type' => 2, 'email' => self::NEW_EMAIL]);

        $this->assertSame(400, $result['status']);
        $this->assertSame([], $this->deliveries);
        $this->assertFalse(Cache::has(self::STATE_KEY));
        $this->assertFalse(Cache::has('new_email_'.self::NEW_EMAIL));
        $this->assertSame(self::ORIGINAL_EMAIL, DB::table('clients')->where('id', 7)->value('email'));
    }

    public function test_original_email_code_success_allows_sending_the_new_email_code(): void
    {
        $this->verifyOriginalEmail();
        $this->assertSame(self::ORIGINAL_EMAIL, Cache::get(self::STATE_KEY)['email']);
        $this->travel(6)->seconds(); // The existing send throttle is five seconds.

        $result = $this->invoke('change_email', ['type' => 2, 'email' => self::NEW_EMAIL]);

        $this->assertSame(200, $result['status']);
        $this->assertCount(2, $this->deliveries);
        $this->assertSame(self::NEW_EMAIL, $this->deliveries[1]['email']);
        $this->assertSame($this->deliveries[1]['code'], Cache::get('new_email_'.Cache::get(self::STATE_KEY)['nonce'].'_'.self::NEW_EMAIL));
        $this->assertSame(self::ORIGINAL_EMAIL, DB::table('clients')->where('id', 7)->value('email'));
    }

    public function test_original_email_verification_expires_after_ten_minutes_without_sliding_on_read(): void
    {
        $this->verifyOriginalEmail();
        $this->travel(299)->seconds();
        $this->assertSame(200, $this->invoke('change_email', ['type' => 2, 'email' => self::NEW_EMAIL])['status']);
        $this->assertSame(self::ORIGINAL_EMAIL, Cache::get(self::STATE_KEY)['email']);
        $this->travel(300)->seconds();
        $this->assertSame(self::ORIGINAL_EMAIL, Cache::get(self::STATE_KEY)['email']);
        $this->travel(2)->seconds();

        $this->assertFalse(Cache::has(self::STATE_KEY));
        $this->assertSame(400, $this->invoke('change_email', ['type' => 2, 'email' => 'another-change@example.invalid'])['status']);
        $this->assertCount(2, $this->deliveries);
        $this->assertFalse(Cache::has(self::STATE_KEY));
    }

    public function test_wrong_original_email_code_cannot_create_the_verified_marker(): void
    {
        Cache::put('ori_email_'.self::ORIGINAL_EMAIL, 123456, 600);

        $result = $this->invoke('change_email_handle', [
            'type' => 1, 'email' => self::ORIGINAL_EMAIL, 'code' => 'wrong',
        ]);

        $this->assertSame(['status' => 400, 'msg' => '验证码错误'], $result);
        $this->assertFalse(Cache::has(self::STATE_KEY));
        $this->assertSame(123456, Cache::get('ori_email_'.self::ORIGINAL_EMAIL));
        $this->assertSame([], $this->deliveries);
    }

    public function test_expired_original_email_code_cannot_create_the_verified_marker(): void
    {
        Cache::put('ori_email_'.self::ORIGINAL_EMAIL, 123456, 600);
        $this->travel(601)->seconds();

        $result = $this->invoke('change_email_handle', [
            'type' => 1, 'email' => self::ORIGINAL_EMAIL, 'code' => 123456,
        ]);

        $this->assertSame(['status' => 400, 'msg' => '过期的验证'], $result);
        $this->assertFalse(Cache::has(self::STATE_KEY));
        $this->assertSame([], $this->deliveries);
    }

    public function test_another_email_or_changed_original_does_not_authorize_replacement(): void
    {
        Cache::put('ori_email_'.self::NEW_EMAIL, 123456, 600);
        $this->assertSame(400, $this->invoke('change_email_handle', [
            'type' => 1, 'email' => self::NEW_EMAIL, 'code' => 123456,
        ])['status']);
        $this->assertFalse(Cache::has(self::STATE_KEY));
        $this->verifyOriginalEmail();
        DB::table('clients')->where('id', 7)->update(['email' => 'updated@example.invalid']);
        $this->travel(6)->seconds();
        $this->assertSame(400, $this->invoke('change_email', ['type' => 2, 'email' => self::NEW_EMAIL])['status']);
        $this->assertCount(1, $this->deliveries);
    }

    private function verifyOriginalEmail(): void
    {
        $this->assertSame(200, $this->invoke('change_email', [
            'type' => 1, 'email' => self::ORIGINAL_EMAIL,
        ])['status']);
        $this->assertCount(1, $this->deliveries);
        $this->assertSame(self::ORIGINAL_EMAIL, $this->deliveries[0]['email']);
        $this->assertSame(200, $this->invoke('change_email_handle', [
            'type' => 1, 'email' => self::ORIGINAL_EMAIL, 'code' => $this->deliveries[0]['code'],
        ])['status']);
    }

    private function invoke(string $method, array $input): array
    {
        $request = Request::create('/synthetic-email-change', 'POST', $input + ['captcha' => '']);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $legacy = new ThinkRequest($request);
        // Keep the real action, model, validation and cache. The constructor
        // concerns authenticated-page setup, supplied here as a trusted uid.
        $controller = (new \ReflectionClass(UserController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, $legacy);
        return $controller->{$method}($legacy)->getData(true);
    }
}
