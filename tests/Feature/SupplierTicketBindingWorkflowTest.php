<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class SupplierTicketBindingWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    private const OLD_ENDPOINT = 'http://127.0.0.1:1/old';
    private const NEW_ENDPOINT = 'http://127.0.0.1:1/new';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'role', 'role_user', 'user_token', 'auth_rule', 'auth_access', 'activity_log', 'admin_log', 'plugin',
            'zjmf_finance_api', 'upper_reaches_res', 'products', 'host', 'ticket', 'ticket_reply', 'ticket_deliver',
            'ticket_deliver_products', 'ticket_deliver_department', 'ticket_department_upstream',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        DB::table('user')->insert(['id' => 1, 'user_login' => 'supplier-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('zjmf_finance_api')->insert([
            ['id' => 21, 'type' => 'zjmf_api', 'name' => 'Supplier One', 'hostname' => self::OLD_ENDPOINT, 'username' => 'original',
                'password' => aesPasswordEncode('original-key'), 'product_num' => 24, 'status' => 1],
            ['id' => 22, 'type' => 'zjmf_api', 'name' => 'Supplier Two', 'hostname' => self::NEW_ENDPOINT, 'username' => 'new-owner',
                'password' => aesPasswordEncode('new-owner-key'), 'product_num' => 7, 'status' => 1],
            ['id' => 23, 'type' => 'manual', 'name' => 'Manual Supplier', 'hostname' => '', 'username' => '',
                'password' => '', 'product_num' => 0, 'status' => 0],
        ]);
    }

    #[DataProvider('boundProducts')]
    public function test_supplier_deletion_keeps_references_from_the_effective_instance_binding(string $driver, string $supplierField, bool $snapshot): void
    {
        $supplier = $driver === 'manual' ? 23 : 21;
        DB::table('products')->insert(['id' => 4, 'api_type' => $driver, $supplierField => $supplier]);
        DB::table('host')->insert(['id' => 51, 'productid' => 4, 'uid' => 7, 'dcimid' => 913]);
        if ($snapshot) {
            $this->backfillBindings();
            DB::table('products')->where('id', 4)->update(['api_type' => 'normal', $supplierField => 0]);
        }

        $this->withSession(['ADMIN_ID' => 1])->deleteJson('/admin/zjmf_finance_api/'.$supplier)
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('zjmf_finance_api', ['id' => $supplier]);

        $this->deleteJson('/admin/zjmf_finance_api/22')->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseMissing('zjmf_finance_api', ['id' => 22]);
    }

    public static function boundProducts(): iterable
    {
        yield 'historical ZJMF' => ['zjmf_api', 'zjmf_api_id', true];
        yield 'historical WHMCS' => ['whmcs', 'zjmf_api_id', true];
        yield 'historical manual' => ['manual', 'upper_reaches_id', true];
        yield 'legacy manual' => ['manual', 'upper_reaches_id', false];
    }

    #[DataProvider('failedProbes')]
    public function test_failed_probe_preserves_the_supplier_and_its_cached_session(array $responses): void
    {
        Cache::put('zjmf_finance_jwt_21', 'original-session');
        $before = DB::table('zjmf_finance_api')->find(21);
        $transport = $this->transport($responses);

        $this->withSession(['ADMIN_ID' => 1])->putJson('/admin/zjmf_finance_api', $this->supplierForm())
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertEquals($before, DB::table('zjmf_finance_api')->find(21));
        $this->assertSame('original-session', Cache::get('zjmf_finance_jwt_21'));
        $this->assertSame(self::NEW_ENDPOINT.'/edited/zjmf_api_login', $transport->calls[0]['url']);
        $this->assertSame('original', $transport->calls[0]['stored_username']);
        $this->assertSame('original-session', $transport->calls[0]['cached_session']);
        $this->assertDatabaseEmpty('activity_log');
    }

    public static function failedProbes(): iterable
    {
        yield 'login refused' => [[['status' => 400, 'msg' => 'Invalid credentials']]];
        yield 'catalog refused' => [[['status' => 200, 'jwt' => 'candidate-session'], ['status' => 400, 'msg' => 'Catalog unavailable']]];
        yield 'malformed upstream payload' => [[['status' => 200, 'jwt' => 'candidate-session'], null]];
    }

    public function test_successful_edit_probes_both_steps_before_saving_even_if_the_name_is_unchanged(): void
    {
        Cache::put('zjmf_finance_jwt_21', 'original-session');
        $transport = $this->transport([['status' => '200', 'jwt' => 'candidate-session'], ['status' => 200, 'data' => ['count' => '31']]]);

        $this->withSession(['ADMIN_ID' => 1])->putJson('/admin/zjmf_finance_api', $this->supplierForm('Supplier One'))
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame([
            self::NEW_ENDPOINT.'/edited/zjmf_api_login', self::NEW_ENDPOINT.'/edited/cart/all',
        ], array_column($transport->calls, 'url'));
        $this->assertSame(['original', 'original'], array_column($transport->calls, 'stored_username'));
        $this->assertSame(['original-session', 'original-session'], array_column($transport->calls, 'cached_session'));
        $this->assertSame(['Authorization: Bearer candidate-session'], $transport->calls[1]['header']);
        $this->assertDatabaseHas('zjmf_finance_api', [
            'id' => 21, 'hostname' => self::NEW_ENDPOINT.'/edited', 'username' => 'edited',
            'password' => aesPasswordEncode('edited-key'), 'product_num' => 31,
        ]);
        $this->assertNotSame('original-session', Cache::get('zjmf_finance_jwt_21'));
    }

    public function test_outbound_ticket_and_reply_keep_the_instance_supplier_department_host_and_attachment_destinations(): void
    {
        DB::table('products')->insert(['id' => 4, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 21, 'upstream_pid' => 601]);
        DB::table('host')->insert(['id' => 51, 'productid' => 4, 'uid' => 7, 'dcimid' => 913]);
        $this->backfillBindings();
        DB::table('products')->where('id', 4)->update(['zjmf_api_id' => 22, 'upstream_pid' => 602]);
        DB::table('ticket_deliver')->insert(['id' => 1, 'mask_keywords' => '']);
        DB::table('ticket_deliver_products')->insert(['tdid' => 1, 'pid' => 4]);
        DB::table('ticket_deliver_department')->insert(['tdid' => 1, 'dptid' => 3]);
        DB::table('ticket_department_upstream')->insert([
            ['dptid' => 3, 'api_id' => 21, 'upstream_dptid' => 63], ['dptid' => 3, 'api_id' => 22, 'upstream_dptid' => 64],
        ]);
        DB::table('ticket')->insert(['id' => 41, 'uid' => 7, 'host_id' => 51, 'dptid' => 3, 'title' => 'Fixture task', 'content' => 'Fixture issue', 'attachment' => 'file^issue.txt']);
        DB::table('ticket_reply')->insert(['id' => 98, 'tid' => 41, 'content' => 'Fixture reply', 'attachment' => 'file^reply.txt']);
        $transport = $this->transport([
            ['status' => '200', 'jwt' => 'original-session'], ['status' => 200, 'data' => ['tid' => 781]], ['status' => 200],
        ]);

        DB::table('host')->where('id', 51)->update(['uid' => 8]);
        DB::table('ticket')->where('id', 41)->update(['upstream_tid' => 781]);
        $host = new \App\Services\Logic\Host();
        $this->assertSame(406, $host->createTicket(51, 41)['status']);
        $this->assertSame(406, $host->replyTicket(51, ['tid' => 41])['status']);
        $this->assertFalse(ticketDeliver(41));
        $this->assertFalse(ticketReplyDeliver(98));
        $this->assertSame([], $transport->calls);
        $this->assertSame([], $transport->uploads);
        DB::table('host')->where('id', 51)->update(['uid' => 7]);
        DB::table('ticket')->where('id', 41)->update(['upstream_tid' => 0]);
        $this->assertTrue(ticketDeliver(41));
        $this->assertTrue(ticketReplyDeliver(98));

        $this->assertSame([
            self::OLD_ENDPOINT.'/zjmf_api_login', self::OLD_ENDPOINT.'/ticket/create', self::OLD_ENDPOINT.'/ticket/reply',
        ], array_column($transport->calls, 'url'));
        $this->assertSame([
            [self::OLD_ENDPOINT.'/upload_image', 'issue.txt'], [self::OLD_ENDPOINT.'/upload_image', 'reply.txt'],
        ], $transport->uploads);
        $this->assertSame(913, $transport->calls[1]['data']['hostid']);
        $this->assertSame(63, $transport->calls[1]['data']['dptid']);
        $this->assertSame(['remote-issue.txt'], $transport->calls[1]['data']['attachment']);
        $this->assertEquals(781, $transport->calls[2]['data']['tid']);
        $this->assertSame(['remote-reply.txt'], $transport->calls[2]['data']['attachment']);
        $this->assertDatabaseHas('ticket', ['id' => 41, 'is_deliver' => 1, 'upstream_tid' => 781]);
        $this->assertDatabaseHas('ticket_reply', ['id' => 98, 'is_deliver' => 1]);
    }

    private function backfillBindings(): void
    {
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
    }

    private function supplierForm(string $name = 'Updated Supplier'): array
    {
        return ['id' => 21, 'name' => $name, 'type' => 'zjmf_api', 'hostname' => self::NEW_ENDPOINT.'/edited',
            'username' => 'edited', 'password' => 'edited-key', 'des' => '', 'contact_way' => ''];
    }

    private function transport(array $responses): LegacyHttpClient
    {
        $transport = new class($responses) extends LegacyHttpClient {
            public array $calls = [];
            public array $uploads = [];

            public function __construct(private array $responses) {}

            public function request($url, $data = [], $timeout = 30, $request = 'POST', $header = [])
            {
                $this->calls[] = ['url' => $url, 'data' => $data, 'header' => $header, 'request' => $request,
                    'stored_username' => DB::table('zjmf_finance_api')->find(21)?->username,
                    'cached_session' => Cache::get('zjmf_finance_jwt_21')];

                return array_shift($this->responses);
            }

            public function upload($url, $filepath, $filename)
            {
                $this->uploads[] = [$url, $filename];

                return json_encode(['status' => 200, 'savename' => 'remote-'.$filename]);
            }
        };
        $this->app->instance(LegacyHttpClient::class, $transport);

        return $transport;
    }
}
