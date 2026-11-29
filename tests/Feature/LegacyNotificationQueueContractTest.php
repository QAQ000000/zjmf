<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class LegacyNotificationQueueContractTest extends TestCase
{
    private QueueContractEmailProbe $email;
    private QueueContractSmsProbe $sms;
    private int $previousReporting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->previousReporting = error_reporting(E_ALL & ~E_DEPRECATED);
        config([
            'database.connections.sqlite.prefix' => 'shd_',
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'laravel_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'sqlite',
        ]);
        DB::purge('sqlite');
        $this->app->forgetInstance('queue.failer');
        foreach (['2026_11_28_000001_create_failed_jobs_table.php', '2026_11_28_000002_create_laravel_jobs_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        foreach (['shd_allow_email_send_queue', 'shd_allow_sms_send_queue', 'shd_allow_sms_send', 'shd_allow_sms_send_global'] as $setting) {
            DB::table('configuration')->insert(['setting' => $setting, 'value' => '1']);
        }
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('send_close')->default(0);
            foreach (['username', 'phonenumber', 'companyname', 'email', 'lastloginip', 'address1', 'qq'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('lastlogin')->default(0);
            $table->integer('create_time')->default(0);
            $table->integer('usertype')->default(1);
            $table->integer('status')->default(1);
            $table->integer('second_verify')->default(0);
            $table->integer('email_remind')->default(1);
            $table->integer('is_login_sms_reminder')->default(1);
            $table->string('phone_code')->default('86');
            $table->string('password')->default('');
        });
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic client', 'phonenumber' => '13800138000']);
        Schema::create('message_template', function (Blueprint $table) {
            $table->integer('id');
            $table->string('template_id');
            $table->text('content');
            $table->string('sms_operator');
            $table->integer('status');
        });
        DB::table('message_template')->insert([
            ['id' => 9, 'template_id' => 'generic-type-nine', 'content' => 'Generic {code}', 'sms_operator' => 'synthetic', 'status' => 2],
            ['id' => 93, 'template_id' => 'selected-marketing-template', 'content' => 'Selected {code}', 'sms_operator' => 'synthetic', 'status' => 2],
        ]);
        Schema::create('message_template_link', function (Blueprint $table) {
            $table->integer('type');
            $table->integer('sms_temp_id');
            $table->integer('range_type');
            $table->string('sms_operator');
            $table->integer('is_use')->default(1);
        });
        DB::table('message_template_link')->insert(['type' => 9, 'sms_temp_id' => 9, 'range_type' => 0, 'sms_operator' => 'synthetic']);

        $this->email = new QueueContractEmailProbe();
        $this->sms = new QueueContractSmsProbe();
        $this->app->instance(Email::class, $this->email);
        $this->app->instance(Sms::class, $this->sms);
    }

    protected function tearDown(): void
    {
        error_reporting($this->previousReporting);
        parent::tearDown();
    }

    public function test_queued_email_keeps_the_target_admin_source_ip_and_other_arguments(): void
    {
        $result = (new Email())->sendEmailBase(41, 'Synthetic reminder', 'support', false, true,
            'cc@example.invalid', 'bcc@example.invalid', 'Synthetic body', 'one.txt,two.txt', 12, '198.51.100.7');
        $this->assertTrue($result);
        $data = json_decode(DB::table('laravel_jobs')->sole()->payload, true)['data']['data'];
        $this->assertSame(12, $data['adminid']);
        $this->assertSame('198.51.100.7', $data['ip']);

        $this->runWorker('default');

        $this->assertSame([[41, 'Synthetic reminder', 'support', true, true,
            'cc@example.invalid', 'bcc@example.invalid', 'Synthetic body', 'one.txt,two.txt', 12, '198.51.100.7']], $this->email->calls);
        $this->assertSame(0, DB::table('laravel_jobs')->count());
    }

    public function test_direct_email_keeps_its_existing_return_and_sync_argument(): void
    {
        DB::table('configuration')->where('setting', 'shd_allow_email_send_queue')->update(['value' => '0']);
        $this->email->result = ['status' => 'synthetic-result'];
        $this->assertSame($this->email->result, $this->email->sendEmailBase(41, 'Synthetic', 'general', false, false, '', '', '', '', 12, '198.51.100.7'));
        $this->assertSame(false, $this->email->calls[0][3]);
        $this->assertSame([12, '198.51.100.7'], array_slice($this->email->calls[0], -2));
        $this->assertSame(0, DB::table('laravel_jobs')->count());
    }

    public function test_queued_and_direct_marketing_sms_use_the_selected_template(): void
    {
        $queued = (new Sms())->sendSmsForMarerking('13800138000', 93, ['code' => 'synthetic'], false, 7, 0, true);
        $this->assertSame(200, $queued['status']);
        $data = json_decode(DB::table('laravel_jobs')->sole()->payload, true)['data']['data'];
        $this->assertSame(9, $data['type']);
        $this->assertSame(93, $data['msgid']);
        $this->runWorker('default');

        $queuedDelivery = $this->sms->deliveries[0];
        $this->assertSame('selected-marketing-template', $queuedDelivery[0]['template_id']);
        $this->assertSame(['code' => 'synthetic'], $queuedDelivery[1]);
        $this->assertSame(2, $queuedDelivery[2]);
        DB::table('configuration')->where('setting', 'shd_allow_sms_send_queue')->update(['value' => '0']);
        $direct = $this->sms->sendSmsForMarerking('13800138000', 93, ['code' => 'synthetic'], false, 7, 0, true);
        $this->assertSame(200, $direct['status']);
        $this->assertSame($queuedDelivery, $this->sms->deliveries[1]);
        $this->assertSame(0, DB::table('laravel_jobs')->count());
    }

    public function test_regular_type_nine_sms_still_uses_the_type_mapping(): void
    {
        (new Sms())->sendSms(9, '13800138000', ['code' => 'synthetic'], false, 7);
        $data = json_decode(DB::table('laravel_jobs')->sole()->payload, true)['data']['data'];
        $this->assertArrayNotHasKey('msgid', $data);
        $this->runWorker('default');

        $this->assertSame('generic-type-nine', $this->sms->deliveries[0][0]['template_id']);
        $this->assertSame('synthetic', $this->sms->deliveries[0][1]['code']);
    }

    public function test_marketing_sync_keeps_its_legacy_delayed_queue_behavior(): void
    {
        (new Sms())->sendSmsForMarerking('13800138000', 93, ['code' => 'synthetic'], true, 7, 30);
        $this->runWorker('default');

        $this->assertSame([], $this->sms->deliveries);
        $next = DB::table('laravel_jobs')->sole();
        $this->assertSame('SendActivationMarketing', $next->queue);
        $this->assertGreaterThan(time(), $next->available_at);
        $wrapper = json_decode($next->payload, true)['data'];
        $this->assertSame('app\\common\\job\\SendActivationMarketing', $wrapper['job']);
        $data = json_decode($wrapper['data'], true);
        $this->assertSame(93, $data['msgid']);
        $this->assertSame('sms_queue', $data['queue_type']);
        $this->assertSame('synthetic', $data['code']);
    }

    public static function notificationJobs(): array
    {
        return [
            'email' => [\app\queue\job\SendMail::class, 'mail-contract', ['relid' => 41, 'name' => 'Synthetic reminder', 'adminid' => 12, 'ip' => '198.51.100.7']],
            'sms' => [\app\queue\job\SendSms::class, 'sms-contract', ['type' => 9, 'phone' => '13800138000', 'param' => ['code' => 'synthetic'], 'sync' => false, 'uid' => 7]],
        ];
    }

    #[DataProvider('notificationJobs')]
    public function test_exceptions_retain_queue_payload_and_attempts_then_reach_the_failure_limit(string $jobClass, string $queue, array $data): void
    {
        $this->email->throws = true;
        $this->sms->throws = true;
        \think\Queue::push($jobClass, $data, $queue);
        $original = DB::table('laravel_jobs')->sole()->payload;

        $this->runWorker($queue, 2);

        $retry = DB::table('laravel_jobs')->sole();
        $this->assertSame($queue, $retry->queue);
        $this->assertSame($original, $retry->payload);
        $this->assertSame(1, $retry->attempts);
        $this->assertNull($retry->reserved_at);
        $this->assertSame(0, DB::table('failed_jobs')->count());

        $this->runWorker($queue, 2);

        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $failed = DB::table('failed_jobs')->sole();
        $this->assertSame($queue, $failed->queue);
        $this->assertSame($original, $failed->payload);
        $this->assertStringContainsString('Synthetic notification transport failure', $failed->exception);
    }

    #[DataProvider('notificationJobs')]
    public function test_existing_non_exception_delivery_failure_is_not_changed_into_a_retry(string $jobClass, string $queue, array $data): void
    {
        $this->email->result = false;
        $this->sms->result = ['status' => 'error', 'msg' => 'Synthetic rejection'];
        \think\Queue::push($jobClass, $data, $queue);
        $this->runWorker($queue);

        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public static function customerLoginRoutes(): array
    {
        return ['Home' => [false], 'OpenAPI' => [true]];
    }

    #[DataProvider('customerLoginRoutes')]
    public function test_client_login_enqueues_both_channels_without_loopback_or_direct_delivery(bool $openApi): void
    {
        $this->configureLoginRoutes();
        $email = 'queued-login@example.invalid';
        $password = 'Synthetic-queued-login';
        DB::table('clients')->where('id', 7)->update(['email' => $email, 'password' => cmf_password($password)]);
        foreach (['nav_group_user', 'nav_group'] as $table) {
            Schema::create($table, function (Blueprint $table): void {
                $table->integer('id');
                $table->integer('uid')->default(0);
            });
        }
        DB::table('configuration')->insert(['setting' => 'allow_login_email', 'value' => '1']);
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($listener);
        DB::table('configuration')->insert([
            ['setting' => 'domain', 'value' => 'http://'.stream_socket_get_name($listener, false)],
            ['setting' => 'curlTime', 'value' => '1'],
        ]);
        try {
            $response = $openApi
                ? $this->postJson('/openapi/login', ['phone' => null, 'phone_code' => null, 'email' => [
                    'email' => $email, 'password' => $password, 'idtoken' => '',
                ]])
                : $this->postJson('/login_pass_email', ['email' => $email, 'password' => password_encrypt($password), 'captcha' => '']);
            $response->assertOk()->assertJsonPath('status', 200);
            $this->assertFalse(@stream_socket_accept($listener, 0), 'Login made a loopback HTTP request');
        } finally {
            fclose($listener);
        }

        $this->assertSame([], $this->email->calls);
        $this->assertSame([], $this->sms->deliveries);
        $this->assertSame(['mail', 'sms'], DB::table('laravel_jobs')->orderBy('id')->pluck('queue')->all());

        $this->runWorker('mail,sms');
        $this->sms->result = ['status' => 'error', 'msg' => 'Synthetic SMS rejection'];
        $this->runWorker('mail,sms');
        $this->assertSame(1, DB::table('laravel_jobs')->sole()->attempts);
        $this->sms->result = ['status' => 'success', 'content' => 'Synthetic delivery'];
        $this->runWorker('mail,sms');

        $this->assertSame([[7, '登录提醒', 'general', true, false, '', '', '', '', '', '198.51.100.9']], $this->email->calls);
        $this->assertCount(2, $this->sms->deliveries);
        $this->assertSame($this->sms->deliveries[0][0], $this->sms->deliveries[1][0]);
        $this->assertSame($this->sms->deliveries[0][1]['time'], $this->sms->deliveries[1][1]['time']);
        $this->assertSame('13800138000', $this->sms->deliveries[0][0]['mobile']);
        $this->assertSame('198.51.100.9', $this->sms->deliveries[0][1]['address']);
        $this->assertSame('Synthetic client', $this->sms->deliveries[0][1]['username']);
        $this->assertDatabaseCount('laravel_jobs', 0);
    }

    public static function adminLoginFailures(): array
    {
        return ['wrong password' => [false], 'failure limit reached' => [true], 'unknown admin' => [null]];
    }

    #[DataProvider('adminLoginFailures')]
    public function test_admin_login_failure_is_queued_for_known_accounts_and_worker_retries_delivery(?bool $atLimit): void
    {
        $this->configureLoginRoutes();
        Schema::create('user', function (Blueprint $table): void {
            $table->integer('id');
            $table->string('user_login');
            $table->string('user_pass');
            $table->string('user_email')->default('admin-login@example.invalid');
            $table->integer('user_type')->default(1);
            $table->integer('user_status')->default(1);
            $table->integer('last_login_time')->default(0);
            $table->string('last_login_ip')->default('');
        });
        DB::table('user')->insert(['id' => 12, 'user_login' => 'queue-admin', 'user_pass' => cmf_password('Known-admin-password')]);
        $mail = $this->configureMailTransport();
        if ($atLimit) {
            Cache::put('admin_user_login_error_num_queue-admin', 3);
        }
        $reason = match ($atLimit) {
            true => 'ADMIN_USER_DISABLE',
            false => 'PASSWORD_NOT_RIGHT',
            null => 'USERNAME_NOT_EXIST',
        };
        $this->postJson('/admin/login', ['username' => $atLimit === null ? 'unknown-admin' : 'queue-admin', 'password' => 'Wrong-password', 'captcha' => ''])
            ->assertOk()->assertJsonPath('msg', lang($reason));

        $this->assertSame([], $mail->calls);
        if ($atLimit === null) {
            $this->assertDatabaseCount('laravel_jobs', 0);
            $this->assertDatabaseCount('activity_log', 1);
            return;
        }
        $queued = DB::table('laravel_jobs')->sole();
        $this->assertSame('mail', $queued->queue);
        $payload = json_decode($queued->payload, true, flags: JSON_THROW_ON_ERROR)['data']['data'];
        $this->assertSame(12, $payload['adminid']);
        $this->assertSame('198.51.100.9', $payload['ip']);

        $mail->result = ['status' => 'error', 'msg' => 'Synthetic SMTP rejection'];
        $this->runWorker('mail', 2);
        $retry = DB::table('laravel_jobs')->sole();
        $this->assertSame($queued->payload, $retry->payload);
        $this->assertSame(1, $retry->attempts);

        $mail->result = ['status' => 'success'];
        $this->runWorker('mail', 2);
        $this->assertCount(2, $mail->calls);
        $this->assertSame($mail->calls[0], $mail->calls[1]);
        $this->assertSame('admin-login@example.invalid', $mail->calls[1]['email']);
        $this->assertSame('Login from 198.51.100.9', $mail->calls[1]['subject']);
        $this->assertStringContainsString('198.51.100.9', $mail->calls[1]['content']);
        $this->assertDatabaseHas('email_log', ['uid' => 12, 'status' => 1, 'is_admin' => 1, 'ip' => '198.51.100.9']);
        $this->assertDatabaseHas('email_log', ['uid' => 12, 'status' => 0, 'is_admin' => 1, 'fail_reason' => 'Synthetic SMTP rejection']);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_removed_sms_template_is_not_retried_as_a_provider_failure(): void
    {
        DB::table('message_template')->delete();
        \app\queue\job\SendSms::push([
            'type' => 9, 'phone' => '13800138000', 'param' => [], 'uid' => 7,
            'retry_on_delivery_failure' => true,
        ], 'sms');

        $this->runWorker('sms');

        $this->assertSame([], $this->sms->deliveries);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    private function configureLoginRoutes(): void
    {
        $this->withoutExceptionHandling();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        config([
            'database.authcode' => 'synthetic-queue-login-auth-code',
            'message_template_type' => [['id' => 9, 'name' => 'login_sms_remind']],
        ]);
        DB::table('configuration')->whereIn('setting', ['shd_allow_email_send_queue', 'shd_allow_sms_send_queue'])->update(['value' => '0']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'queue_login_cookie']);
        Schema::create('options', function (Blueprint $table): void {
            $table->string('option_name');
            $table->text('option_value');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->integer('create_time');
            foreach (['description', 'user', 'usertype', 'uid', 'ipaddr', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->string($column);
            }
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->string('sessionid');
        });
        Schema::create('blacklist', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->string('ip');
            $table->integer('create_time');
            $table->integer('type');
        });
    }

    private function configureMailTransport(): QueueContractMailTransport
    {
        Schema::create('email_templates', function (Blueprint $table): void {
            foreach (['type', 'name', 'name_en', 'disabled', 'language', 'subject', 'message', 'attachments', 'copyto', 'blind_copy_to'] as $column) {
                $table->string($column)->default('');
            }
        });
        DB::table('email_templates')->insert([
            'type' => 'admin', 'name' => '【管理员】登录提醒', 'disabled' => '0', 'subject' => 'Login from {ACTION_IP}',
        ]);
        Schema::create('email_log', function (Blueprint $table): void {
            foreach (['uid', 'subject', 'message', 'create_time', 'to', 'cc', 'bcc', 'status', 'fail_reason', 'is_admin', 'attachments', 'ip', 'port'] as $column) {
                $table->string($column);
            }
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->string('name');
            $table->string('module');
            $table->string('config');
            $table->integer('status');
        });
        DB::table('plugin')->insert(['name' => 'Syntheticmail', 'module' => 'mail', 'config' => '{}', 'status' => 1]);
        DB::table('configuration')->insert(['setting' => 'email_operator', 'value' => 'Syntheticmail']);
        $plugin = 'mail\\syntheticmail\\SyntheticmailPlugin';
        if (!class_exists($plugin, false)) {
            class_alias(QueueContractMailTransport::class, $plugin);
        }
        $transport = new QueueContractMailTransport();
        $this->app->instance($plugin, $transport);
        $this->app->forgetInstance(Email::class);

        return $transport;
    }

    private function runWorker(string $queue, int $tries = 3): void
    {
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => $queue, '--once' => true,
            '--tries' => $tries, '--sleep' => 0, '--timeout' => 30, '--force' => true,
        ])->assertExitCode(0);
    }
}

class QueueContractEmailProbe extends Email
{
    public array $calls = [];
    public bool $throws = false;
    public mixed $result = true;

    public function __construct() {}

    public function sendEmailBaseFinal($relid, $name, $type = 'product', $sync = false, $admin = false, $cc = '', $bcc = '', $message = '', $attachments = '', $adminid = '', $ip = '')
    {
        $this->calls[] = func_get_args();
        if ($this->throws) {
            throw new RuntimeException('Synthetic notification transport failure');
        }

        return $this->result;
    }
}

class QueueContractMailTransport
{
    public array $calls = [];
    public array $result = ['status' => 'success'];

    public function send(array $message): array
    {
        $this->calls[] = $message;

        return $this->result;
    }
}

class QueueContractSmsProbe extends Sms
{
    public array $deliveries = [];
    public bool $throws = false;
    public array $result = ['status' => 'success', 'content' => 'Synthetic delivery'];

    public function __construct() {}

    public function getSmsOperator($rangeType) { return 'synthetic'; }

    public function send($param, $templateParam, $rangeType)
    {
        $this->deliveries[] = func_get_args();
        if ($this->throws) {
            throw new RuntimeException('Synthetic notification transport failure');
        }

        return $this->result;
    }

    public function sms_log($type, $range_type, $phone, $params, $uid = '', $status = 1, $admin = 0, $wx = 0, $msg = '', $content = '') { return 1; }
}
