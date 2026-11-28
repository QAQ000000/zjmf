<?php

namespace Tests\Feature;

use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use Illuminate\Database\Schema\Blueprint;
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
