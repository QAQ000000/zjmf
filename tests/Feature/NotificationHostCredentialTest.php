<?php

namespace Tests\Feature;

use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Services\Notifications\HostPasswordRedaction;
use App\Services\System\DriverLifecycleData;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Queue;

final class NotificationHostCredentialTest extends TestCase
{
    use ProductEditDatabase;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->secret = bin2hex(random_bytes(12)).'-$2&copy;<>"';
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => config('database.default'),
            'queue.connections.database.table' => 'laravel_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => config('database.default'),
        ]);
        foreach (['2026_11_28_000001_create_failed_jobs_table.php', '2026_11_28_000002_create_laravel_jobs_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'host', 'products', 'orders', 'invoices', 'invoice_items',
            'email_templates', 'email_log', 'message_log', 'message_template', 'message_template_link', 'plugin', 'user',
        ]);
        DB::table('clients')->insert(['id' => 7, 'email' => 'fixture@example.invalid', 'username' => 'Fixture']);
        DB::table('products')->insert(['id' => 21, 'name' => 'Fixture product']);
        DB::table('configuration')->insert(array_map(static fn (string $setting, string $value) => compact('setting', 'value'),
            ['shd_allow_sms_send', 'shd_allow_sms_send_queue', 'shd_allow_email_send_queue', 'email_operator'],
            ['1', '1', '1', 'Notificationprobe']));
        DB::table('message_template')->insert([
            'id' => 31, 'template_id' => 'credential-test', 'content' => 'Login {product_passwd}', 'sms_operator' => 'fixture', 'status' => 2,
        ]);
        DB::table('message_template_link')->insert(['type' => 9, 'sms_temp_id' => 31, 'range_type' => 0, 'sms_operator' => 'fixture', 'is_use' => 1]);
    }

    public static function hostFormats(): iterable
    {
        yield 'legacy host ciphertext' => [false];
        yield 'current host ciphertext' => [true];
    }

    #[DataProvider('hostFormats')]
    public function test_host_mail_delivers_the_original_password_and_redacts_success_and_failure_history(bool $current): void
    {
        $this->insertHost($current);
        $mail = $this->mailTransport();
        DB::table('email_templates')->insert([
            'name' => 'Host credentials', 'type' => 'product', 'disabled' => 0,
            'subject' => 'Login {PRODUCT_PASSWD}', 'message' => '<p>Login {PRODUCT_PASSWD}</p>',
        ]);
        $email = app(Email::class);
        $email->sendEmailBase(11, 'Host credentials', 'product');
        $this->runWorker('mail');
        $mail->result = ['status' => 'error', 'msg' => $this->secret];
        $email->sendEmailBaseFinal(11, 'Host credentials', 'product');

        $this->assertCount(2, $mail->calls);
        foreach ($mail->calls as $call) {
            $this->assertTrue($call['subject'] === 'Login '.$this->secret);
            $this->assertTrue($call['content'] === '<p>Login '.$this->secret.'</p>');
        }
        $this->assertDatabaseHas('email_log', ['status' => 1, 'subject' => 'Login [已隐藏]', 'message' => '<p>Login [已隐藏]</p>']);
        $this->assertDatabaseHas('email_log', ['status' => 0, 'fail_reason' => '通知投递失败']);
        $this->assertFalse(str_contains(serialize(DB::table('email_log')->get()->all()), $this->secret));
    }

    public function test_legacy_mail_worker_keeps_the_body_out_of_recipient_fields_and_nested_jobs(): void
    {
        $this->insertHost(true);
        $mail = $this->mailTransport();
        DB::table('email_templates')->insert([
            'name' => 'Credentials', 'type' => 'product', 'disabled' => 0,
            'subject' => 'Login', 'message' => 'template',
        ]);
        Queue::push('app\\common\\job\\SendActivationMailBase', [
            'relid' => 11, 'subject' => 'Credentials', 'type' => 'product', 'cc' => '', 'bcc' => '',
            'message' => $this->secret, 'attachments' => '',
        ], 'sendActivationMailBase');
        $this->assertStringContainsString('notification_ciphertext', DB::table('laravel_jobs')->sole()->payload);
        $this->runWorker('sendActivationMailBase');
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertCount(1, $mail->calls);
        $this->assertTrue($mail->calls[0]['content'] === $this->secret);
        $this->assertFalse(str_contains(serialize(DB::table('email_log')->get()->all()), $this->secret));
    }

    public function test_native_mail_with_rendered_password_can_be_retried_without_plaintext(): void
    {
        $this->insertHost(true);
        $mail = $this->mailTransport();
        $id = DB::table('email_templates')->insertGetId([
            'name' => 'Host credentials', 'type' => 'product', 'disabled' => 0,
            'subject' => 'Login', 'message' => '{PRODUCT_PASSWD}',
        ]);
        $email = app(Email::class);
        $email->sendEmail($id, 11);
        $this->assertTrue($mail->calls[0]['content'] === $this->secret);
        $this->assertDatabaseHas('email_log', ['message' => '[已隐藏]']);

        SendMailJob::dispatch([
            'relid' => 11, 'name' => 'Host credentials', 'type' => 'product', 'message' => $this->secret,
            'retry_on_delivery_failure' => true,
        ]);
        $pending = DB::table('laravel_jobs')->sole();
        $this->assertStringContainsString('notification_ciphertext', $pending->payload);
        $this->assertFalse(str_contains($pending->payload, $this->secret));
        $mail->result = ['status' => 'error', 'msg' => $this->secret];
        $this->runWorker('mail', 1);
        $failed = DB::table('failed_jobs')->sole();
        $this->assertSame($pending->payload, $failed->payload);
        $this->assertFalse(str_contains($failed->exception, $this->secret));
        $this->artisan('queue:retry', ['id' => [$failed->uuid]])->assertExitCode(0);
        $mail->result = ['status' => 'success'];
        $this->runWorker('mail');
        $this->assertCount(3, $mail->calls);
        $this->assertTrue($mail->calls[1]['content'] === $this->secret);
        $this->assertTrue($mail->calls[2]['content'] === $this->secret);
        $this->assertFalse(str_contains(serialize(DB::table('email_log')->get()->all()), $this->secret));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_bulk_email_keeps_literal_password_and_delayed_mail_retries_without_plaintext(): void
    {
        $this->insertHost(true);
        $mail = $this->mailTransport();
        $email = app(Email::class);
        $body = $email->withHostPasswordRedaction(new HostPasswordRedaction, static function () use ($email): string {
            $body = $email->replaceEmailContentParams('Login &lt;b&gt;{PRODUCT_PASSWD}&lt;/b&gt;',
                ['id' => 7, 'host_id' => 11, 'productid' => 21, 'invoiceid' => 0]);
            $email->sendEmailDiy(7, 'Direct', $body, '', 'general');

            return $body;
        });
        $this->assertTrue($mail->calls[0]['content'] === 'Login <b>'.$this->secret.'</b>');
        $this->assertDatabaseHas('email_log', ['subject' => 'Direct', 'message' => 'Login <b>[已隐藏]</b>']);

        $email->sendEmailDiy(7, 'Login '.$this->secret, $body, '', 'general', true, delay_time: 10);
        $pending = DB::table('laravel_jobs')->sole();
        $this->assertFalse(str_contains($pending->payload, $this->secret));
        $this->assertStringContainsString('notification_ciphertext', $pending->payload);
        DB::table('laravel_jobs')->update(['available_at' => time()]);
        $mail->result = ['status' => 'error', 'msg' => $this->secret];
        $this->runWorker('SendActivationMarketing');
        $this->assertCount(2, $mail->calls);
        $this->assertSame($pending->payload, DB::table('laravel_jobs')->sole()->payload);
        $mail->result = ['status' => 'success'];
        $this->runWorker('SendActivationMarketing');
        $this->assertCount(3, $mail->calls);
        $this->assertTrue($mail->calls[2]['content'] === $body);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseHas('email_log', ['status' => 0, 'subject' => '', 'message' => '', 'fail_reason' => '通知投递失败']);
    }

    public function test_native_sms_keeps_password_encrypted_on_failure_and_manual_retry(): void
    {
        $sms = $this->smsTransport();
        $sms->reject = true;
        SendSmsJob::dispatch([
            'type' => 9, 'phone' => '13800138000', 'param' => ['product_passwd' => $this->secret], 'retry_on_delivery_failure' => true,
        ]);
        $pending = DB::table('laravel_jobs')->sole();
        $this->assertStringContainsString('notification_ciphertext', $pending->payload);
        $this->assertFalse(str_contains($pending->payload, $this->secret));
        $this->runWorker('sms', 1);
        $failed = DB::table('failed_jobs')->sole();
        $this->assertSame($pending->payload, $failed->payload);
        $this->assertFalse(str_contains($failed->exception, $this->secret));
        $this->assertDatabaseHas('message_log', ['status' => 0, 'params' => '[]', 'content' => 'Login {product_passwd}']);
        $this->artisan('queue:retry', ['id' => [$failed->uuid]])->assertExitCode(0);
        $sms->reject = false;
        $this->runWorker('sms');
        $this->assertSame([true, true], $sms->receivedPassword);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('message_log', ['status' => 1, 'params' => '[]']);
        $this->assertFalse(str_contains(serialize(DB::table('message_log')->get()->all()), $this->secret));
    }

    public function test_delayed_marketing_sms_and_old_plaintext_job_deliver_and_redact(): void
    {
        $sms = $this->smsTransport();
        $sms->sendSmsForMarerking('13800138000', 31, ['product_passwd' => $this->secret], true, 7, 0, true);
        $this->runWorker('sms');
        $pending = DB::table('laravel_jobs')->sole();
        $this->assertSame('SendActivationMarketing', $pending->queue);
        $this->assertStringContainsString('notification_ciphertext', $pending->payload);
        $this->assertFalse(str_contains($pending->payload, $this->secret));
        $this->runWorker('SendActivationMarketing');
        $this->assertSame([2], $sms->ranges);

        $old = new SendSmsJob;
        $old->payload = ['type' => 9, 'phone' => '13800138000', 'param' => ['product_passwd' => $this->secret]];
        dispatch($old);
        $this->runWorker('sms');
        $this->assertSame([true, true], $sms->receivedPassword);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertFalse(str_contains(serialize(DB::table('message_log')->get()->all()), $this->secret));
    }

    public function test_bad_ciphertext_fails_before_sms_delivery(): void
    {
        $sms = $this->smsTransport();
        $job = new SendSmsJob(['type' => 9, 'phone' => '13800138000', 'param' => ['product_passwd' => $this->secret]]);
        $job->payload['param']['product_passwd']['notification_ciphertext'] = 'zcred:1:damaged';
        dispatch($job);
        $this->runWorker('sms', 1);

        $this->assertSame([], $sms->receivedPassword);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('message_log', 0);
    }

    #[DataProvider('hostFormats')]
    public function test_sms_template_parameter_paths_use_the_host_credential_format(bool $current): void
    {
        $this->insertHost($current);
        $host = (array) DB::table('host')->where('id', 11)->first();
        $sms = app(Sms::class);
        $this->assertTrue($sms->templateParam([], $host)['product_passwd'] === $this->secret);
        $template = ['content' => 'Login @var(product_passwd)'];
        $parameters = $sms->replaceSMSContentParams([], $host, $template, 'submail', []);
        $this->assertTrue($parameters['product_passwd'] === $this->secret);
    }

    public function test_mail_subclasses_can_keep_the_original_method_signatures(): void
    {
        $email = new class extends Email
        {
            public function sendEmailDiy($relid, $subject, $message = '', $attachments = '', $type = 'product', $sync = false, $cc = '', $bcc = '', $delay_time = 0)
            {
                return $message;
            }

            public function replaceEmailContentParams($email_content = '', $client = [])
            {
                return $email_content;
            }
        };
        $result = $email->withHostPasswordRedaction(new HostPasswordRedaction,
            static fn () => $email->sendEmailDiy(7, 'Subject', $email->replaceEmailContentParams('Body')));

        $this->assertSame('Body', $result);
    }

    private function runWorker(string $queue, int $tries = 3): void
    {
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => $queue, '--once' => true, '--tries' => $tries,
            '--sleep' => 0, '--timeout' => 30, '--force' => true,
        ])->assertExitCode(0);
    }

    private function insertHost(bool $current): void
    {
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21,
            'password' => $current ? CredentialCipher::encrypt($this->secret, 'host') : cmf_encrypt($this->secret, config('zjmf.aes.key')),
        ]);
    }

    private function mailTransport(): NotificationMailProbe
    {
        app(DriverLifecycleData::class)->ensure();
        DB::table('plugin')->insert(['name' => 'Notificationprobe', 'module' => 'mail', 'config' => '{}', 'status' => 1]);
        $alias = 'mail\\notificationprobe\\NotificationprobePlugin';
        if (! class_exists($alias, false)) {
            class_alias(NotificationMailProbe::class, $alias);
        }
        $mail = new NotificationMailProbe;
        $this->app->instance($alias, $mail);

        return $mail;
    }

    private function smsTransport(): Sms
    {
        $sms = new class($this->secret) extends Sms
        {
            public array $receivedPassword = [];

            public array $ranges = [];

            public bool $reject = false;

            public function __construct(private readonly string $expected) {}

            public function getSmsOperator($rangeType)
            {
                return 'fixture';
            }

            public function send($param, $templateParam, $rangeType)
            {
                $this->receivedPassword[] = ($templateParam['product_passwd'] ?? null) === $this->expected;
                $this->ranges[] = $rangeType;

                return ['status' => $this->reject ? 'error' : 'success', 'msg' => $this->expected, 'content' => $this->expected];
            }
        };
        $this->app->instance(Sms::class, $sms);

        return $sms;
    }
}

final class NotificationMailProbe
{
    public array $calls = [];

    public array $result = ['status' => 'success'];

    public function send(array $payload): array
    {
        $this->calls[] = $payload;

        return $this->result;
    }
}
