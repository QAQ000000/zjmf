<?php

namespace {
    final class AdminTicketHostUpstreamFixture
    {
        public static array $response = [];

        public static function install(): void
        {
            // Only install inside the isolated resource-adapter test process.
            function resourceCurl(...$arguments): array
            {
                return AdminTicketHostUpstreamFixture::$response;
            }
        }
    }
}

namespace Tests\Feature {
    use App\Services\Http\LegacyHttpClient;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use Tests\Support\ProductEditDatabase;
    use Tests\TestCase;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class AdminTicketHostMissingDefaultsTest extends TestCase
    {
        use ProductEditDatabase;

        protected function setUp(): void
        {
            parent::setUp();
            $this->createProductEditTables([
                'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access', 'clients', 'configuration', 'host', 'products', 'currencies',
                'ticket', 'ticket_department', 'ticket_department_admin', 'ticket_reply', 'ticket_status',
                'activity_log', 'admin_log', 'cancel_requests', 'host_config_options', 'product_config_links',
                'product_config_groups', 'product_config_options', 'product_config_options_sub', 'product_groups',
                'customfields', 'customfieldsvalues', 'product_upgrade_products', 'servers', 'plugin', 'upgrades',
                'invoices', 'invoice_items', 'orders', 'hook_plugin', 'zjmf_finance_api', 'pricing', 'renew_cycle',
            ]);
            config(['page' => 1, 'limit' => 20]);
            DB::table('user')->insert([
                ['id' => 1, 'user_login' => 'admin', 'user_status' => 1, 'last_login_time' => time(), 'is_sale' => 0, 'only_mine' => 0],
                ['id' => 2, 'user_login' => 'sales', 'user_status' => 1, 'last_login_time' => time(), 'is_sale' => 1, 'only_mine' => 1],
            ]);
            DB::table('role')->insert(['id' => 1, 'status' => 1]);
            DB::table('role_user')->insert([['role_id' => 1, 'user_id' => 1], ['role_id' => 1, 'user_id' => 2]]);
            DB::table('clients')->insert([
                ['id' => 7, 'username' => 'Owned', 'currency' => 1, 'sale_id' => 2, 'credit' => '5.25'],
                ['id' => 8, 'username' => 'Other', 'currency' => 1, 'sale_id' => 3, 'credit' => '9.75'],
            ]);
            DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
            DB::table('products')->insert(['id' => 5, 'name' => 'Product', 'gid' => 1, 'type' => 'other', 'api_type' => 'normal', 'pay_type' => '{"pay_type":"free"}']);
            DB::table('product_groups')->insert(['id' => 1, 'name' => 'Products']);
            DB::table('host')->insert([
                ['id' => 51, 'uid' => 7, 'productid' => 5, 'billingcycle' => 'monthly', 'amount' => '13.55', 'firstpaymentamount' => '15.75', 'domainstatus' => 'Active', 'upstream_cost' => '12.34'],
                ['id' => 52, 'uid' => 8, 'productid' => 5, 'billingcycle' => 'monthly', 'amount' => '21.75', 'firstpaymentamount' => '22.25', 'domainstatus' => 'Active', 'upstream_cost' => '20.25'],
            ]);
            DB::table('ticket_department')->insert([['id' => 3, 'name' => 'Support'], ['id' => 4, 'name' => 'Sales']]);
            DB::table('ticket_department_admin')->insert(['admin_id' => 1, 'dptid' => 3]);
            DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Pending', 'color' => '#f00']);
            DB::table('ticket')->insert(['id' => 11, 'uid' => 7, 'tid' => '100011', 'host_id' => 51, 'dptid' => 3, 'status' => 1, 'handle' => 1, 'create_time' => time(), 'last_reply_time' => time()]);
            $this->withSession(['ADMIN_ID' => 1]);
            $this->withoutExceptionHandling();
        }

        public static function absentTicketIds(): array
        {
            return [
                'transfer choices' => ['GET', '/admin/ticket_transfer_list', []],
                'unknown transfer choices' => ['GET', '/admin/ticket_transfer_list?id=999', []],
                'receive' => ['PUT', '/admin/ticket_receive', []],
                'transfer' => ['PUT', '/admin/ticket_transfer', []],
                'edit' => ['POST', '/admin/save_ticket', []],
                'reply' => ['POST', '/admin/reply_ticket', ['content' => 'No ticket selected']],
                'note' => ['POST', '/admin/add_ticket_note', ['content' => 'No ticket selected']],
            ];
        }

        #[DataProvider('absentTicketIds')]
        public function test_ticket_actions_reject_missing_or_stale_ids_without_touching_the_first_ticket(string $method, string $uri, array $payload): void
        {
            $before = (array) DB::table('ticket')->find(11);
            $this->json($method, $uri, $payload)->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', lang('ID_ERROR'));
            $this->assertSame($before, (array) DB::table('ticket')->find(11));
        }

        public static function missingCustomers(): array
        {
            return [['/admin/client_ticket'], ['/admin/ticket_detail_host'], ['/admin/client_ticket?uid=0'], ['/admin/ticket_detail_host?uid=0']];
        }

        #[DataProvider('missingCustomers')]
        public function test_ticket_customer_helpers_reject_absent_customer_ids(string $uri): void
        {
            $this->getJson($uri)->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '用户不能为空');
        }

        public function test_client_ticket_pagination_defaults_and_explicit_product_scope_are_preserved(): void
        {
            $this->getJson('/admin/client_ticket?uid=7')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.meta.page', 1)->assertJsonPath('data.meta.limit', 10)->assertJsonPath('data.meta.total', 1)
                ->assertJsonPath('data.ticket_data.0.id', 11);
            $this->getJson('/admin/client_ticket?uid=7&limit=25&page=1&hostid=52')->assertOk()
                ->assertJsonPath('data.meta.limit', 25)->assertJsonPath('data.meta.total', 0)->assertJsonPath('data.ticket_data', []);
        }

        public function test_ticket_host_choices_apply_configured_pagination_before_integer_conversion(): void
        {
            DB::table('host')->insert(['id' => 53, 'uid' => 7, 'productid' => 5, 'billingcycle' => 'monthly', 'domainstatus' => 'Active']);
            config(['page' => 2, 'limit' => 1]);
            $this->getJson('/admin/ticket_detail_host?uid=7')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('total', 2)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 51)
                ->assertJsonPath('data.0.amount', '¥13.55元')->assertJsonPath('data.0.related', 0);
            $this->getJson('/admin/ticket_detail_host?uid=7&page=1&limit=2&hostid=51')->assertOk()->assertJsonCount(2, 'data')
                ->assertJsonPath('data.1.related', 1);
        }

        public function test_unknown_ticket_host_dictionaries_and_currency_do_not_hide_the_amount(): void
        {
            DB::table('host')->where('id', 51)->update(['billingcycle' => 'legacy', 'domainstatus' => 'Unknown']);
            DB::table('clients')->where('id', 7)->update(['currency' => 999]);
            $this->getJson('/admin/ticket_detail_host?uid=7')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.0.billingcycle', '')->assertJsonPath('data.0.domainstatus', '')
                ->assertJsonPath('data.0.status_color', '')->assertJsonPath('data.0.amount', '13.55');
        }

        public function test_ticket_statistics_defaults_dates_and_pagination_without_division_by_zero(): void
        {
            $this->getJson('/admin/ticket_statistics')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.page', 1)->assertJsonPath('data.limit', 20)->assertJsonPath('data.sum', 1)
                ->assertJsonPath('data.max_page', 1)->assertJsonPath('data.list.0.ticket_count', 1);
            $this->getJson('/admin/ticket_statistics?page=2&limit=3&start=1&end=2')->assertOk()
                ->assertJsonPath('data.page', 2)->assertJsonPath('data.limit', 3)->assertJsonPath('data.start', 1)
                ->assertJsonPath('data.end', 2)->assertJsonPath('data.list', []);
        }

        public function test_existing_ticket_transfer_choices_remain_available(): void
        {
            $this->getJson('/admin/ticket_transfer_list?id=11')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.departments.0.id', 4)->assertJsonPath('data.admins', []);
        }

        public static function invalidServices(): array
        {
            return [
                'no customer' => ['', '客户编号未找到'],
                'zero customer' => ['?uid=0', '客户编号未找到'],
                'unknown customer' => ['?uid=999', '客户编号未找到'],
                'missing product' => ['?uid=7&hostselect=999', '未找到客户产品'],
                'other customers product' => ['?uid=7&hostselect=52', '未找到客户产品'],
            ];
        }

        #[DataProvider('invalidServices')]
        public function test_service_details_never_default_to_an_arbitrary_customer(string $query, string $message): void
        {
            $this->getJson('/admin/clients_services'.$query)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
        }

        public function test_default_host_selection_preserves_owned_host_and_normal_amounts(): void
        {
            $this->getJson('/admin/clients_services?uid=7')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.hostid', 51)->assertJsonPath('data.host_data.uid', 7)
                ->assertJsonPath('data.host_data.amount', $this->localDecimal('13.55'))->assertJsonPath('data.host_data.firstpaymentamount', $this->localDecimal('15.75'));
        }

        private function localDecimal(string $amount): string|float
        {
            return DB::connection()->getDriverName() === 'mysql' ? $amount : (float) $amount;
        }

        public static function upstreamResponses(): iterable
        {
            foreach (['zjmf_api', 'resource'] as $driver) {
                foreach ([
                    'failure' => ['status' => 400, 'msg' => 'Unavailable'],
                    'no data' => ['status' => 200],
                    'empty data' => ['status' => 200, 'data' => []],
                    'null host' => ['status' => 200, 'data' => ['host_data' => null]],
                    'partial host' => ['status' => 200, 'data' => ['host_data' => ['amount' => '21.75']]],
                ] as $name => $response) {
                    yield $driver.' '.$name => [$driver, $response];
                }
            }
        }

        #[DataProvider('upstreamResponses')]
        public function test_upstream_details_keep_local_amounts_when_headers_are_unavailable_or_partial(string $driver, array $response): void
        {
            DB::table('products')->where('id', 5)->update(['api_type' => $driver, 'zjmf_api_id' => 1, 'upstream_pid' => 99]);
            DB::table('host')->where('id', 51)->update(['dcimid' => 15]);
            if ($driver === 'resource') {
                \AdminTicketHostUpstreamFixture::$response = $response;
                \AdminTicketHostUpstreamFixture::install();
            } else {
                DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://header.example.invalid']);
                Cache::put('zjmf_finance_jwt_1', 'fixture-session', 60);
                $this->mock(LegacyHttpClient::class)->shouldReceive('request')->twice()->andReturn($response, ['status' => 200, 'data' => ['products' => ['name' => 'Supplier']]]);
            }
            $result = $this->getJson('/admin/clients_services?uid=7')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.host_data.amount', $this->localDecimal('13.55'))->assertJsonPath('data.module_power_status', false)
                ->assertJsonPath('data.module_admin_main_area', []);
            if ($driver === 'zjmf_api') {
                $result->assertJsonPath('data.upstream_host.amount', '12.34');
            } elseif (isset($response['data']['host_data']['amount'])) {
                $result->assertJsonPath('data.upstream_host.amount', '21.75');
            } else {
                $result->assertJsonPath('data.upstream_host', []);
            }
        }

        public static function invalidTransfers(): array
        {
            return [
                'empty form' => [[], '接收用户不能为空'],
                'missing host' => [['transfer_uid' => 8], '产品不能为空'],
                'unknown host' => [['transfer_uid' => 8, 'hostid' => 999], '产品未找到'],
                'unknown customer' => [['transfer_uid' => 999, 'hostid' => 51], '接收用户不存在'],
                'same customer' => [['transfer_uid' => 7, 'hostid' => 51], '用户相同，不能转移'],
            ];
        }

        #[DataProvider('invalidTransfers')]
        public function test_transfer_validates_before_host_owner_or_language_reads(array $payload, string $message): void
        {
            $this->postJson('/admin/clients_services/transfer', $payload)->assertOk()
                ->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
            $this->assertSame(7, DB::table('host')->where('id', 51)->value('uid'));
            $this->assertEquals(13.55, DB::table('host')->where('id', 51)->value('amount'));
            $this->assertEquals(5.25, DB::table('clients')->where('id', 7)->value('credit'));
        }

        public function test_successful_transfer_keeps_amounts_and_logs_even_without_legacy_language_keys(): void
        {
            DB::table('invoices')->insert([
                ['id' => 101, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'product', 'subtotal' => '13.55', 'total' => '13.55'],
                ['id' => 102, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '22.25', 'total' => '22.25'],
            ]);
            DB::table('orders')->insert(['id' => 91, 'uid' => 7, 'invoiceid' => 101]);
            DB::table('host')->where('id', 51)->update(['orderid' => 91]);
            $this->postJson('/admin/clients_services/transfer', ['hostid' => 51, 'transfer_uid' => 8])->assertOk()->assertJsonPath('status', 200);
            $this->assertSame(8, DB::table('host')->where('id', 51)->value('uid'));
            $this->assertEquals(13.55, DB::table('host')->where('id', 51)->value('amount'));
            $this->assertEquals(5.25, DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertEquals(9.75, DB::table('clients')->where('id', 8)->value('credit'));
            $this->assertSame(2, DB::table('activity_log')->count());
            $this->assertGreaterThan(0, DB::table('invoices')->where('id', 101)->value('delete_time'));
            $this->assertEquals(13.55, DB::table('invoices')->where('id', 101)->value('total'));
            $this->assertSame(0, DB::table('invoices')->where('id', 102)->value('delete_time'));
            $this->assertEquals(22.25, DB::table('invoices')->where('id', 102)->value('total'));
        }

        public static function missingRenewalIds(): array
        {
            return [[''], ['?hostid=0'], ['?hostid=999&billingcycles=monthly']];
        }

        #[DataProvider('missingRenewalIds')]
        public function test_renewal_missing_or_deleted_host_returns_the_existing_id_error(string $query): void
        {
            $this->getJson('/admin/clients_services/host_renew'.$query)->assertOk()
                ->assertJsonPath('status', 400)->assertJsonPath('msg', lang('ID_ERROR'));
        }

        public function test_sales_scope_still_rejects_other_customer_service_details_and_transfers(): void
        {
            $this->withSession(['ADMIN_ID' => 2]);
            $this->getJson('/admin/clients_services?uid=8')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
            $this->postJson('/admin/clients_services/transfer', ['hostid' => 52, 'transfer_uid' => 7])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
            $this->getJson('/admin/clients_services/host_renew?hostid=52&billingcycles=monthly')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
            $this->getJson('/admin/client_ticket?uid=8')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
            $this->getJson('/admin/ticket_detail_host?uid=8')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
            $this->getJson('/admin/ticket_transfer_list?id=11')->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', lang('ID_ERROR'));
            $this->assertSame(8, DB::table('host')->where('id', 52)->value('uid'));
        }

        public function test_service_helpers_still_require_a_real_admin_session(): void
        {
            session()->forget('ADMIN_ID');
            $this->getJson('/admin/clients_services?uid=7')->assertOk()->assertJsonPath('status', 405);
            $this->getJson('/admin/ticket_detail_host?uid=7')->assertOk()->assertJsonPath('status', 405);
        }
    }
}
