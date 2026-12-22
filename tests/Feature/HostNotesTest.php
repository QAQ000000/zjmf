<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ClientsServicesController;
use App\Services\Bots\BotNotifications;
use App\Services\Logic\Host;
use App\Services\Logic\HostDriverDispatcher;
use App\Support\Credentials\HostNotes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HostNotesTest extends TestCase
{
    use ProductEditDatabase;

    private const HEADER = "产品名称：测试产品\nIP地址：192.0.2.1\n附加IP：192.0.2.2/192.0.2.3\n主机名：host.example.invalid\n用户名：fixture\n";

    private const FOOTER = "操作系统：Fixture Linux\n端口：2222\nID：70";

    public static function historicalNotes(): array
    {
        $clean = self::HEADER.self::FOOTER;
        $original = self::HEADER."密码：fixture-secret\n".self::FOOTER;
        $manual = "客户说明\n密码：普通备注中的字样\n操作系统：Fixture Linux\n端口：22\nID：70";
        $incomplete = self::HEADER."密码：未确认来源\n文字备注";

        return [
            'empty note' => ['', ''],
            'manual note with similar labels' => [$manual, $manual],
            'incomplete snapshot' => [$incomplete, $incomplete],
            'LF' => [$original, $clean],
            'CRLF' => [str_replace("\n", "\r\n", $original), str_replace("\n", "\r\n", $clean)],
            'CR' => [str_replace("\n", "\r", $original), str_replace("\n", "\r", $clean)],
            'empty password' => [self::HEADER."密码：\n".self::FOOTER, $clean],
            'mixed separators and multiline password' => [
                "前置说明\r\n".self::HEADER."密码：fixture-secret\r\n第二行\r\n".self::FOOTER."\r\n\r\n ".$manual."\n",
                "前置说明\r\n".$clean."\r\n\r\n ".$manual."\n",
            ],
            'multiple snapshots' => [$original."\n\n".$original, $clean."\n\n".$clean],
            'incomplete snapshot before complete snapshot' => [
                $incomplete."\n".$original, $incomplete."\n".$clean,
            ],
        ];
    }

    #[DataProvider('historicalNotes')]
    public function test_redaction_preserves_contents_outside_the_generated_password_segment(string $notes, string $expected): void
    {
        $redacted = HostNotes::redact($notes);
        $this->assertSame($expected, $redacted);
        $this->assertSame($redacted, HostNotes::redact($redacted));
    }

    public static function terminationModes(): array
    {
        return ['admin termination' => [''], 'automatic deletion' => ['cron']];
    }

    #[DataProvider('terminationModes')]
    public function test_termination_persists_the_snapshot_without_password(string $mode): void
    {
        $this->seedHost([
            'dcimid' => 70, 'username' => 'fixture', 'password' => cmf_encrypt('fixture-termination-secret'),
            'dedicatedip' => '192.0.2.1', 'assignedips' => '192.0.2.2,192.0.2.3',
            'os' => 'Fixture Linux', 'port' => 2222, 'notes' => '先前的备注',
        ]);
        $this->createProductEditTables(['dcim_buy_record', 'zjmf_finance_api']);
        app(HostDriverDispatcher::class)->register('manual', ['terminate'], static fn () => ['status' => 200]);
        $this->mock(BotNotifications::class)->shouldReceive('hostChanged')->once();
        $service = new Host;
        $service->is_admin = true;

        $this->assertSame(200, $service->terminate(42, $mode)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 42, 'domainstatus' => 'Deleted', 'password' => '',
            'notes' => str_replace("\n", "\r\n", self::HEADER.self::FOOTER),
        ]);
        $log = DB::table('activity_log')->where('type_data_id', 42)->value('description');
        $this->assertStringNotContainsString('fixture-termination-secret', $log);
        $this->assertStringContainsString($mode === 'cron' ? '产品到期后未续费' : '模块命令:删除成功', $log);
    }

    public function test_admin_save_redacts_submitted_snapshots_and_logs_only_the_change(): void
    {
        $this->seedHost(['notes' => self::HEADER."密码：fixture-old-secret\n".self::FOOTER]);
        $this->createProductEditTables([
            'customfields', 'customfieldsvalues', 'host_config_options', 'product_config_options',
            'product_config_options_sub', 'servers',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->id());
        $controller = (new ReflectionClass(ClientsServicesController::class))->newInstanceWithoutConstructor();
        $controller->lang = get_system_langs();
        $this->app->instance(ClientsServicesController::class, $controller);
        $this->withoutExceptionHandling();
        $payload = [
            'hostid' => 42, 'oldproductid' => 3, 'productid' => 3, 'regdate' => 1700000000,
            'firstpaymentamount' => 0, 'amount' => 0, 'oldnextduedate' => 1702592000, 'nextduedate' => 1702592000,
            'billingcycle' => 'monthly', 'payment' => 'alipay', 'domain' => 'host.example.invalid',
            'domainstatus' => 'Active', 'auto_terminate_end_cycle' => 'false', 'configoption' => [],
            'notes' => self::HEADER."密码：fixture-new-secret\n".self::FOOTER."\n密码：手写备注原文",
        ];

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', $payload)
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'notes' => self::HEADER.self::FOOTER."\n密码：手写备注原文"]);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $logs = DB::table('activity_log')->pluck('description')->implode("\n");
        $this->assertSame(1, substr_count($logs, '管理员备注发生修改'));
        foreach (['fixture-old-secret', 'fixture-new-secret', '手写备注原文'] as $noteText) {
            $this->assertStringNotContainsString($noteText, $logs);
        }
    }

    private function seedHost(array $fields): void
    {
        config(['zjmf.paths.plugins' => base_path('tests/Fixtures/host-notes-no-plugins')]);
        $this->createProductEditTables(['activity_log', 'admin_log', 'clients', 'configuration', 'host', 'products', 'user']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host-notes-fixture']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin']);
        DB::table('clients')->insert(['id' => 7, 'email' => 'customer@example.invalid']);
        DB::table('products')->insert(['id' => 3, 'name' => '测试产品', 'type' => 'other', 'api_type' => 'manual']);
        DB::table('host')->insert($fields + [
            'id' => 42, 'uid' => 7, 'productid' => 3, 'domainstatus' => 'Active', 'domain' => 'host.example.invalid',
            'regdate' => 1700000000, 'nextduedate' => 1702592000, 'billingcycle' => 'monthly', 'payment' => 'alipay',
            'stream_info' => '',
        ]);
    }
}
