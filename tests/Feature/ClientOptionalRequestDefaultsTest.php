<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CreditLimitController;
use App\Http\LegacyRequest as Request;
use App\Services\Clients\Home\ProfileUpdates;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientOptionalRequestDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'plugin', 'hook', 'hook_plugin',
            'host', 'products', 'invoices', 'invoice_items', 'accounts', 'credit', 'certifi_log',
            'customfields', 'customfieldsvalues', 'activity_log', 'nav_group', 'orders', 'user',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'optional-request-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client', 'status' => 1, 'currency' => 1, 'credit' => '30.50']);
        $this->withoutExceptionHandling();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    public static function paymentPaths(): array
    {
        return [['/start_pay', '406'], ['/openapi/pay', 400]];
    }

    public function test_profile_can_replace_a_missing_gateway_and_log_the_change(): void
    {
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'Hpjpayy']);
        DB::table('plugin')->insert(['module' => 'gateways', 'name' => 'HpjAlipayPay', 'title' => '支付宝', 'status' => 1]);
        $this->putJson('/user_info', ['username' => 'Updated', 'defaultgateway' => 'HpjAlipayPay'], $this->authorization())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'defaultgateway' => 'HpjAlipayPay']);
        $this->assertTrue(DB::table('activity_log')->where('description', 'like', '%Hpjpayy改为支付宝%')->exists());
    }

    public function test_profile_preserves_an_unchanged_legacy_gateway_and_rejects_unavailable_replacements(): void
    {
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'Hpjpayy']);
        DB::table('plugin')->insert(['module' => 'gateways', 'name' => 'DisabledPay', 'title' => '停用', 'status' => 0]);
        $headers = $this->authorization();
        $this->putJson('/user_info', ['username' => 'Updated', 'defaultgateway' => 'Hpjpayy'], $headers)
            ->assertOk()->assertJsonPath('status', 200);
        foreach (['MissingPay', 'DisabledPay', null, ['invalid']] as $invalid) {
            $this->putJson('/user_info', ['username' => 'Rejected', 'defaultgateway' => $invalid], $headers)
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated', 'defaultgateway' => 'Hpjpayy']);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_details_does_not_auto_select_a_replacement_for_a_missing_gateway(): void
    {
        $this->createProductEditTables(['developer', 'client_groups', 'cart_session', 'friendly_links', 'menu_active',
            'system_message', 'zjmf_finance_api', 'certifi_person', 'certifi_company']);
        \Illuminate\Support\Facades\Schema::create('options', static fn ($table) => $table->id());
        foreach (['clientarea_default_themes' => 'QRuser', 'beta_version' => '1', 'second_verify_action_home' => '', 'second_verify_action_home_type' => ''] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'Hpjpayy']);
        DB::table('plugin')->insert(['module' => 'gateways', 'name' => 'HpjWechatPay', 'title' => '微信支付', 'status' => 1]);
        $headers = $this->authorization();
        $this->post('/details', ['username' => 'Updated'], $headers)->assertOk()
            ->assertSee('<option value="" disabled selected>', false);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated', 'defaultgateway' => 'Hpjpayy']);
        $this->post('/details', ['username' => 'Rejected', 'defaultgateway' => 'MissingPay'], $headers)
            ->assertOk()->assertSee('无效支付方式');
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated', 'defaultgateway' => 'Hpjpayy']);
        $this->post('/details', ['username' => 'Updated', 'defaultgateway' => 'HpjWechatPay'], $headers)
            ->assertOk()->assertSee('value="HpjWechatPay" selected', false);
        $this->assertDatabaseHas('clients', ['id' => 7, 'defaultgateway' => 'HpjWechatPay']);
    }

    public function test_profile_preserves_currency_and_preferences_until_explicitly_changed(): void
    {
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'default' => 0, 'prefix' => '$', 'suffix' => '']);
        $original = ['currency' => 2, 'send_close' => 1, 'marketing_emails_opt_in' => 1];
        DB::table('clients')->where('id', 7)->update($original);
        $headers = $this->authorization();
        $this->putJson('/user_info', ['username' => 'Updated'], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated'] + $original);

        $this->putJson('/user_info', ['username' => 'Updated', 'marketing_emails_opt_in' => '0', 'currency' => ''], $headers)
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'marketing_emails_opt_in' => 0, 'currency' => 2, 'send_close' => 1]);
    }

    public function test_profile_omitted_custom_preserves_values_and_explicit_fields_still_validate(): void
    {
        DB::table('customfields')->insert([
            ['id' => 31, 'type' => 'client', 'fieldname' => '备注', 'required' => 0, 'adminonly' => 0, 'relid' => 0],
            ['id' => 32, 'type' => 'client', 'fieldname' => '编号', 'required' => 1, 'adminonly' => 0, 'relid' => 0],
        ]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 32, 'relid' => 7, 'value' => 'old']);
        $headers = $this->authorization();

        $this->putJson('/user_info', ['username' => 'Updated'], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 32, 'relid' => 7, 'value' => 'old']);
        $this->putJson('/user_info', ['username' => 'Rejected', 'custom' => []], $headers)
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '编号必须');
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated']);
        $this->putJson('/user_info', ['username' => 'Updated', 'custom' => [32 => 'new']], $headers)
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 32, 'relid' => 7, 'value' => 'new']);
        $this->assertDatabaseCount('customfieldsvalues', 1);
    }

    public function test_profile_empty_custom_is_not_a_client_column_and_malformed_fields_are_rejected(): void
    {
        $headers = $this->authorization();
        $this->putJson('/user_info', ['username' => 'Updated', 'custom' => []], $headers)
            ->assertOk()->assertJsonPath('status', 200);
        DB::table('customfields')->insert(['id' => 31, 'type' => 'client', 'adminonly' => 1, 'relid' => 0]);
        DB::table('customfields')->insert(['id' => 32, 'type' => 'client', 'adminonly' => 0, 'relid' => 0]);
        foreach ([null, 'bad', false, [31 => 'hidden'], ['bad' => 'value'], [32 => ['nested']]] as $custom) {
            $this->putJson('/user_info', ['username' => 'Rejected', 'custom' => $custom], $headers)
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '参数错误');
        }
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated']);
        $this->assertDatabaseEmpty('customfieldsvalues');
    }

    public function test_profile_write_cannot_reactivate_a_closed_customer(): void
    {
        DB::table('clients')->where('id', 7)->update(['status' => 2]);
        $request = Request::create('/user_info', 'PUT', ['username' => 'Updated', 'status' => 1]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $legacy = new \think\Request($request);
        (new ProfileUpdates($legacy, home_system_lang()))->update($legacy);

        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated', 'status' => 2]);
    }

    #[DataProvider('paymentPaths')]
    public function test_payment_validation_handles_omitted_optional_fields(string $path, int|string $status): void
    {
        foreach ([[], ['invoiceid' => 999], ['invoiceid' => 999, 'payment' => '']] as $payload) {
            $this->postJson($path, $payload, $this->authorization())->assertOk()->assertJsonPath('status', $status);
        }
        $this->assertDatabaseEmpty('accounts');
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('paymentPaths')]
    public function test_gateway_preview_without_an_explicit_gateway_preserves_invoice_and_credit(string $path, int|string $validationStatus): void
    {
        DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'product', 'total' => '18.25']);
        $this->postJson($path, ['invoiceid' => 101, 'flag' => 1], $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.invoiceid', 101)
            ->assertJsonPath('data.payment', '')->assertJsonPath('data.gateway_list', []);
        $this->assertDatabaseHas('invoices', ['id' => 101, 'status' => 'Unpaid', 'total' => '18.25']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '30.50']);
        $this->assertDatabaseEmpty('accounts');
    }

    public function test_missing_or_foreign_invoice_returns_the_existing_business_error(): void
    {
        DB::table('invoices')->insert(['id' => 102, 'uid' => 8, 'status' => 'Unpaid', 'total' => '12.50']);
        foreach ([999, 102] as $id) {
            $this->postJson('/invoice_page', ['invoiceid' => $id], $this->authorization())
                ->assertOk()->assertJsonPath('status', '406')->assertJsonPath('msg', '账单已过期过或未找到');
        }
    }

    public function test_contacts_without_a_selection_keep_an_empty_or_first_owned_record(): void
    {
        $this->getJson('/contacts/index', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.contact_list', []);
        DB::table('contacts')->insert(['id' => 40, 'uid' => 7, 'username' => 'Owned contact', 'permissions' => 'products,profile']);
        $this->getJson('/contacts/index', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.cid', 40)
            ->assertJsonPath('data.contact_data.permissions_arr', ['products', 'profile'])
            ->assertJsonMissingPath('data.contact_data.password');
    }

    public function test_unknown_or_foreign_contact_and_missing_delete_id_return_business_errors(): void
    {
        DB::table('contacts')->insert(['id' => 41, 'uid' => 8, 'username' => 'Foreign contact']);
        foreach ([41, 999] as $id) {
            $this->getJson('/contacts/index?cid='.$id, $this->authorization())->assertOk()->assertJsonPath('status', 400);
        }
        $this->deleteJson('/contacts/del', [], $this->authorization())->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('contacts', ['id' => 41, 'uid' => 8]);
    }

    public function test_certification_polling_without_type_returns_its_empty_state(): void
    {
        $this->getJson('/certifi_ping', $this->authorization())->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('certifi_message.status', 0);
    }

    public function test_stock_lookup_and_host_lookup_handle_omitted_identifiers(): void
    {
        $this->getJson('/cart/stock_control', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.product', null);
        $this->getJson('/cart/hostinfo', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.hosts', []);
    }

    public function test_cancellation_omissions_reach_the_existing_validation_instead_of_array_warnings(): void
    {
        foreach ([
            [[], '未找到该产品'],
            [['id' => 51], '取消类型错误'],
            [['id' => 51, 'type' => 'Immediate'], '您必须提交申请撤销的理由'],
        ] as [$payload, $message]) {
            $this->postJson('/host/cancel', $payload, $this->authorization())->assertOk()
                ->assertJsonPath('status', 406)->assertJsonPath('msg', $message);
        }
    }

    public function test_host_lookup_without_all_keeps_existing_projection_and_client_scope(): void
    {
        DB::table('host')->insert([
            ['id' => 51, 'uid' => 7, 'domain' => 'owned.example.test', 'billingcycle' => 'monthly', 'domainstatus' => 'Active'],
            ['id' => 52, 'uid' => 8, 'domain' => 'foreign.example.test', 'billingcycle' => 'monthly', 'domainstatus' => 'Active'],
        ]);
        $this->getJson('/cart/hostinfo?hostid[]=51&hostid[]=52', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonCount(1, 'data.hosts')
            ->assertJsonPath('data.hosts.0.id', 51)->assertJsonPath('data.hosts.0.domain', 'owned.example.test');
    }

    public function test_credit_statement_details_keep_the_parent_record_and_tolerate_removed_hosts(): void
    {
        $this->registerSqliteSubstringIndex();
        DB::table('invoices')->insert([
            ['id' => 200, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'credit_limit', 'invoice_id' => 0, 'subtotal' => '10.00', 'total' => '10.00'],
            ['id' => 201, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'invoice_id' => 200, 'subtotal' => '10.00', 'total' => '10.00'],
        ]);
        DB::table('invoice_items')->insert(['id' => 211, 'uid' => 7, 'invoice_id' => 201, 'type' => 'host', 'rel_id' => 999, 'description' => 'Historical host', 'amount' => '10.00']);
        $this->getJson('/credit_limit/user_invoice_detail?id=200', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.detail.id', 200)
            ->assertJsonPath('data.invoices.0.invoice_items.0.description', 'Historical host')
            ->assertJsonPath('data.invoices.0.invoice_items.0.hid', 0)
            ->assertJsonPath('data.invoices.0.invoice_items.0.groupid', 1);
    }

    public function test_credit_statement_rejects_a_missing_or_foreign_parent_without_exposing_children(): void
    {
        DB::table('invoices')->insert(['id' => 203, 'uid' => 8, 'type' => 'credit_limit', 'status' => 'Unpaid', 'total' => '9.00']);
        foreach ([203, 999] as $id) {
            $this->getJson('/credit_limit/user_invoice_detail?id='.$id, $this->authorization())->assertOk()->assertJsonPath('status', 400);
        }
    }

    public function test_credit_item_projection_has_an_explicit_empty_detail_and_unknown_type_fallback(): void
    {
        $this->registerSqliteSubstringIndex();
        $request = Request::create('/credit-item-fixture');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        DB::table('invoice_items')->insert(['id' => 213, 'uid' => 7, 'invoice_id' => 202, 'type' => 'legacy-unknown', 'rel_id' => 999]);
        $data = (new CreditLimitController())->getInvoicesDetail(202);
        $this->assertNull($data['detail']);
        $this->assertSame('', $data['invoice_items'][0]['type_zh']);
        $this->assertSame(0, $data['invoice_items'][0]['hid']);
    }

    public function test_credit_statement_upper_amount_filter_does_not_require_a_lower_amount(): void
    {
        $this->assertSame([
            ['i.delete_time', '=', 0], ['i.is_delete', '=', 0], ['i.subtotal', '<=', '25.50'],
        ], (new CreditLimitController())->get_search(['subtotal_big' => '25.50']));
    }

    private function registerSqliteSubstringIndex(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('substring_index', static function (?string $value, string $delimiter, int $count): ?string {
                if ($value === null || $delimiter === '' || $count === 0) {
                    return $value === null ? null : '';
                }

                $parts = explode($delimiter, $value);

                return implode($delimiter, $count > 0 ? array_slice($parts, 0, $count) : array_slice($parts, $count));
            }, 3);
        }
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Fixture client'])];
    }
}
