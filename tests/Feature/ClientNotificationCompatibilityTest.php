<?php

namespace Tests\Feature;

use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Sms;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientNotificationCompatibilityTest extends TestCase
{
    private ClientLoginNotificationProbe $notifications;
    private ClientNotificationSmsProbe $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['database.connections.sqlite.prefix' => 'shd_']);
        DB::purge('sqlite');
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id');
            $table->integer('usertype');
            $table->string('username');
            $table->string('email_remind');
            $table->string('phone_code');
            $table->string('phonenumber');
            $table->string('is_login_sms_reminder');
        });
        DB::table('clients')->insert([
            'id' => 7, 'usertype' => 0, 'username' => 'Synthetic client',
            'email_remind' => '1', 'phone_code' => '86',
            'phonenumber' => '13800138000', 'is_login_sms_reminder' => '1',
        ]);
        Schema::create('message_template_link', function (Blueprint $table): void {
            $table->integer('type');
            $table->integer('range_type');
            $table->string('sms_operator');
            $table->integer('is_use');
        });
        DB::table('message_template_link')->insert([
            ['type' => 9, 'range_type' => 0, 'sms_operator' => 'synthetic-domestic', 'is_use' => 1],
            ['type' => 9, 'range_type' => 1, 'sms_operator' => 'synthetic-international', 'is_use' => 1],
        ]);
        config(['message_template_type' => [['id' => 9, 'name' => 'login_sms_remind']]]);
        $this->app->instance('request', Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '198.51.100.9']));
        $this->notifications = new ClientLoginNotificationProbe();
        $this->sms = new ClientNotificationSmsProbe();
        $this->app->instance(ClientNotifications::class, $this->notifications);
        $this->app->instance(Sms::class, $this->sms);
    }

    public static function recipientRegions(): array
    {
        return [
            'domestic number' => ['13800138000', 0],
            'domestic number with plus code' => ['+8613800138000', 0],
            'domestic number with plain code' => ['8613800138000', 0],
            'international number' => ['7700900123', 1],
        ];
    }

    #[DataProvider('recipientRegions')]
    public function test_sms_policy_preserves_region_selection_and_the_complete_client_array(string $phone, int $region): void
    {
        DB::table('clients')->where('id', 7)->update(['phonenumber' => $phone]);
        $client = $this->client();

        $this->assertSame($client, check_type_is_use(9, 7, $this->sms));
        $this->assertSame([$region], $this->sms->requestedRegions);
        $this->assertSame([], $this->notifications->messages);
    }

    public static function disabledPolicies(): array
    {
        return [
            'no operator' => ['operator'],
            'disabled template' => ['disabled'],
            'wrong operator' => ['other-operator'],
            'missing template' => ['missing'],
        ];
    }

    #[DataProvider('disabledPolicies')]
    public function test_sms_policy_keeps_disabled_and_unconfigured_channels_false(string $policy): void
    {
        if ($policy === 'operator') {
            $this->sms->operators[0] = false;
        } elseif ($policy === 'disabled') {
            DB::table('message_template_link')->where('range_type', 0)->update(['is_use' => 0]);
        } elseif ($policy === 'other-operator') {
            DB::table('message_template_link')->where('range_type', 0)->update(['sms_operator' => 'another-synthetic-operator']);
        } else {
            DB::table('message_template_link')->where('range_type', 0)->delete();
        }

        $this->assertFalse(check_type_is_use(9, 7, $this->sms));
        $this->assertSame([], $this->notifications->messages);
    }

    public static function loginPhoneFormats(): array
    {
        return [
            'plain domestic code' => ['86', '13800138000', '13800138000'],
            'plus domestic code' => ['+86', '13800138000', '13800138000'],
            'plain international code' => ['44', '7700900123', '44-7700900123'],
            'plus international code' => ['+44', '7700900123', '44-7700900123'],
        ];
    }

    #[DataProvider('loginPhoneFormats')]
    public function test_login_reminder_keeps_email_payload_sms_parameters_and_phone_format(string $code, string $phone, string $recipient): void
    {
        DB::table('clients')->where('id', 7)->update(['phone_code' => $code, 'phonenumber' => $phone]);
        $before = time();

        $client = $this->client();
        DB::enableQueryLog();
        $this->assertNull(login_sms_remind($client));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertEmpty(array_filter($queries, static fn (array $query) => str_contains($query['query'], 'shd_clients')));

        $this->assertSame([[
            'relid' => 7, 'name' => '登录提醒', 'type' => 'general',
            'sync' => true, 'admin' => false, 'ip' => '198.51.100.9',
        ]], $this->notifications->emails);
        $this->assertCount(1, $this->notifications->messages);
        $message = $this->notifications->messages[0];
        $params = $message['param'];
        $this->assertSame(['type' => 9, 'phone' => $recipient, 'param' => $params, 'sync' => false, 'uid' => 7], $message);
        $this->assertSame('Synthetic client', $params['username']);
        $this->assertSame('Synthetic client', $params['account']);
        $this->assertSame('198.51.100.9', $params['address']);
        $this->assertGreaterThanOrEqual($before, strtotime($params['time']));
        $this->assertLessThanOrEqual(time(), strtotime($params['time']));
    }

    public function test_resource_clients_keep_the_false_return_and_receive_neither_channel(): void
    {
        DB::table('clients')->where('id', 7)->update(['usertype' => 3]);

        $this->assertFalse(login_sms_remind($this->client()));
        $this->assertSame([], $this->notifications->emails);
        $this->assertSame([], $this->sms->requestedRegions);
        $this->assertSame([], $this->notifications->messages);
    }

    public static function loginChannelSettings(): array
    {
        return [
            'email disabled' => [['email_remind' => '0'], false, true],
            'sms disabled' => [['is_login_sms_reminder' => '0'], true, false],
            'both disabled' => [['email_remind' => '0', 'is_login_sms_reminder' => '0'], false, false],
            'empty phone number' => [['phonenumber' => ''], true, false],
            'missing dialing code' => [['phone_code' => '0'], true, false],
        ];
    }

    #[DataProvider('loginChannelSettings')]
    public function test_login_reminder_preserves_independent_channel_settings(array $changes, bool $email, bool $sms): void
    {
        DB::table('clients')->where('id', 7)->update($changes);

        $this->assertNull(login_sms_remind($this->client()));
        $this->assertCount((int) $email, $this->notifications->emails);
        $this->assertCount((int) $sms, $this->notifications->messages);
    }

    public function test_login_sms_is_not_sent_when_its_template_is_disabled(): void
    {
        DB::table('message_template_link')->where('range_type', 0)->update(['is_use' => 0]);

        $this->assertNull(login_sms_remind($this->client()));
        $this->assertCount(1, $this->notifications->emails);
        $this->assertSame([], $this->notifications->messages);
    }

    private function client(): array
    {
        return (array) DB::table('clients')->where('id', 7)->first();
    }
}

class ClientLoginNotificationProbe extends ClientNotifications
{
    public array $emails = [];
    public array $messages = [];

    protected function sendLoginEmail(array $message): void
    {
        $this->emails[] = $message;
    }

    protected function sendLoginSms(array $message): void
    {
        $this->messages[] = $message;
    }
}

class ClientNotificationSmsProbe extends Sms
{
    public array $operators = [0 => 'synthetic-domestic', 1 => 'synthetic-international'];
    public array $requestedRegions = [];

    public function __construct() {}

    public function getSmsOperator($rangeType)
    {
        $this->requestedRegions[] = $rangeType;

        return $this->operators[$rangeType];
    }
}
