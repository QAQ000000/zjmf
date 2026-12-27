<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class LegacyAsyncTaskSignatureCompatibilityTest extends TestCase
{
    private const DISABLED_TRANSPORT = 'curl_init,curl_setopt,curl_exec,curl_errno,curl_error,curl_getinfo,curl_close,curl_multi_init,curl_multi_add_handle,curl_multi_exec,curl_multi_select,curl_multi_getcontent,curl_multi_remove_handle,curl_multi_close,sleep';

    public function test_flat_payloads_keep_legacy_signatures_and_nested_payloads_cover_their_content(): void
    {
        $result = $this->runPipeline('signatures');
        $this->assertSame($result['legacy'], $result['flat']);
        $this->assertSame(sha1(''), $result['empty']);
        $this->assertSame($result['nested'], $result['reordered']);
        $this->assertNotSame($result['nested'], $result['changed']);
    }

    public static function workloads(): array
    {
        return [
            'unaltered ticket email task' => ['mail', 'sendEmailBase'],
            'nested SMS identity' => ['sms', 'sendSms'],
            'legacy SMS wrapper identity' => ['sms_legacy', 'sendSms'],
            'provisioning' => ['create', 'create'],
            'batch email attachments' => ['batch_mail', 'sendEmailDiy'],
            'batch SMS template' => ['batch_sms', 'sendSmsBefore'],
            'flat system message' => ['system', null],
        ];
    }

    #[DataProvider('workloads')]
    public function test_real_sender_dispatcher_and_receiver_accept_the_same_signature(string $mode, ?string $effect): void
    {
        $result = $this->runPipeline($mode);
        $this->assertSame('', $result['output']);
        $this->assertCount(2, $result['requests']);
        $this->assertCount(2, $result['visits']);
        foreach ($result['visits'] as $index => $visit) {
            $this->assertContains('admin.check', $visit['middleware']);
            $this->assertSame(200, $visit['http_status']);
            $this->assertTrue($visit['cached_before']);
            $this->assertFalse($visit['cached_after']);
            if ($index === 0) {
                $this->assertSame(200, $visit['response']['status']);
                $this->assertSame(200, array_values($visit['response']['data'])[0]['http_code']);
            } else {
                $this->assertNull($visit['response']);
            }
        }
        if ($effect === null) {
            $this->assertSame([], $result['effects']);
            $this->assertCount(1, $result['system_messages']);
            $this->assertSame(7, $result['system_messages'][0]['uid']);
        } else {
            $this->assertSame($effect, $result['effects'][0][0]);
            $this->assertCount(1, $result['effects']);
        }
        if ($mode === 'mail') {
            $this->assertSame([41, '工单已回复提醒', 'support', true, false, '', '', '', '', '', '127.0.0.1'], $result['effects'][0][1]);
        }
        if ($mode === 'batch_mail') {
            $this->assertSame(['one.txt', 'two.txt'], $result['effects'][0][1][3]);
        }
    }

    public function test_multiple_ticket_notifications_continue_through_the_real_resubmission_path(): void
    {
        $result = $this->runPipeline('mail_multiple');
        $this->assertSame('', $result['output']);
        $this->assertSame([41, 42], array_column(array_column($result['effects'], 1), 0));
        $this->assertCount(4, $result['requests']);
    }

    public function test_sms_opt_out_uses_the_identity_inside_the_actual_task_payload(): void
    {
        $result = $this->runPipeline('sms_optout');
        $this->assertSame('', $result['output']);
        $this->assertSame([], $result['effects']);
        $this->assertCount(1, $result['requests']);
    }

    public function test_timeout_probe_always_verifies_https_even_when_supplier_verification_is_disabled(): void
    {
        $options = $this->runPipeline('tls_probe')['requests'][0];
        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertSame(CURLPROTO_HTTPS, $options[CURLOPT_REDIR_PROTOCOLS]);
    }

    public function test_unconfigured_cli_timeout_is_bounded_and_the_custom_admin_worker_receives_the_task(): void
    {
        $result = $this->runPipeline('unconfigured_timeout', 'backoffice');

        $this->assertCount(2, $result['requests']);
        $this->assertSame('https://synthetic.example.invalid/backoffice/async_curl_multi', $result['requests'][0][CURLOPT_URL]);
        $this->assertSame('https://synthetic.example.invalid/backoffice/async', $result['requests'][1][CURLOPT_URL]);
        foreach ($result['requests'] as $options) {
            $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
            $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
            $this->assertSame(CURLPROTO_HTTPS, $options[CURLOPT_REDIR_PROTOCOLS]);
        }
        $this->assertSame(7, $result['requests'][0][CURLOPT_TIMEOUT]);
        $this->assertSame(200, $result['transfer']['http_code']);
        $this->assertSame('sendEmailBase', $result['effects'][0][0]);
    }

    public function test_transport_failures_keep_the_curl_error_without_running_the_worker(): void
    {
        $result = $this->runPipeline('transport_failure');

        $this->assertSame(400, $result['transfer']['status']);
        $this->assertSame(CURLE_OPERATION_TIMEDOUT, $result['transfer']['curl_errno']);
        $this->assertSame([], $result['effects']);
    }

    public static function billingFailures(): array
    {
        return ['partial delivery' => ['billing_partial', ['mail:default' => 'completed', 'mail:client' => 'failed', 'create' => 'completed'], [1, 2, 1]],
            'provisioning awaits details' => ['billing_retryable_create', ['mail:default' => 'completed', 'mail:client' => 'completed', 'create' => 'failed'], [1, 1, 2]],
            'no HTTP response' => ['billing_timeout', ['mail:default' => 'failed', 'mail:client' => 'failed', 'create' => 'failed'], [1, 1, 1]],
            'reply lost after delivery' => ['billing_lost_reply', ['mail:default' => 'completed', 'mail:client' => 'completed', 'create' => 'completed'], [1, 1, 1]]];
    }

    #[DataProvider('billingFailures')]
    public function test_billing_uses_durable_item_results_when_the_legacy_transport_fails(string $mode, array $states, array $calls): void
    {
        $result = $this->runPipeline($mode);

        $this->assertSame($mode === 'billing_lost_reply' ? 'completed' : 'queued', $result['after_first']['dispatch']);
        $this->assertEquals($states, $result['after_first']['states']);
        $this->assertSame('completed', $result['after_retry']['dispatch']);
        $this->assertSame($calls, array_values($result['calls']));
        $this->assertSame(1, $result['ledger_rows']);
        $this->assertSame(15.25, $result['balance']);
        $this->assertSame($mode === 'billing_lost_reply' ? 1 : 2, count($result['requests']));
        if ($mode === 'billing_timeout') {
            $this->assertSame('HTTP 100, cURL 28', $result['after_first']['error']);
        }
    }

    public function test_billing_does_not_repeat_provisioning_with_an_uncertain_outcome(): void
    {
        $result = $this->runPipeline('billing_uncertain_create');

        $this->assertSame('unknown', $result['after_first']['states']['create']);
        $this->assertSame('unknown', $result['after_retry']['states']['create']);
        $this->assertSame('queued', $result['after_retry']['dispatch']);
        $this->assertSame(1, $result['calls']['create']);
    }

    public static function rejectedPayloads(): array
    {
        return [['tampered'], ['missing_token'], ['replay']];
    }

    #[DataProvider('rejectedPayloads')]
    public function test_exact_payload_tokens_and_single_use_replay_checks_are_preserved(string $mode): void
    {
        $result = $this->runPipeline($mode);
        $this->assertSame('fail', $result['output']);
        $this->assertCount($mode === 'replay' ? 1 : 0, $result['effects']);
    }

    public function test_a_wrong_signature_with_an_existing_token_still_rejects_delivery(): void
    {
        $result = $this->runPipeline('invalid_sign');
        $this->assertSame([], $result['effects']);
        $this->assertSame(['status' => 400, 'msg' => 'error'], $result['visits'][0]['response']);
        $this->assertFalse($result['visits'][0]['cached_after']);
    }

    public function test_other_admin_routes_still_require_a_logged_in_admin(): void
    {
        $result = $this->runPipeline('admin_auth');
        $this->assertSame(['status' => 405, 'msg' => '您还没有登录'], $result['auth_response']);
        $this->assertSame([], $result['effects']);
        $this->assertSame([], $result['requests']);
    }

    public static function asyncEndpoints(): array
    {
        return array_map(static fn (string $endpoint) => [$endpoint], [
            'async', 'async_sms', 'async_create', 'async_curl_multi',
            'async_sms_message', 'async_email_message', 'async_system_message',
        ]);
    }

    #[DataProvider('asyncEndpoints')]
    public function test_invalid_tokens_cannot_reach_any_async_business_action(string $endpoint): void
    {
        $result = $this->runPipeline('invalid_token:'.$endpoint);
        $this->assertSame('fail', $result['output']);
        $this->assertSame([], $result['effects']);
        $this->assertSame([], $result['requests']);
        $this->assertSame([], $result['system_messages']);
    }

    private function runPipeline(string $mode, string $adminPath = 'admin'): array
    {
        $process = new Process([
            PHP_BINARY, '-d', 'disable_functions='.self::DISABLED_TRANSPORT,
            dirname(__DIR__).'/Fixtures/legacy_async_pipeline.php', $mode,
        ], dirname(__DIR__, 2), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
            'ADMIN_PATH' => $adminPath,
        ]);
        $process->setTimeout(20);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
