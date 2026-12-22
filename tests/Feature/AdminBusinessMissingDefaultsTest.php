<?php

namespace App\Http\Controllers\Admin {
    final class MissingBusinessDefaultsTransport
    {
        public static array $response = ['status' => 400];
        public static array $requests = [];

        public static function install(): void
        {
            function zjmfCurl($id, $path, $data = [], $timeout = 30, $method = 'POST')
            {
                return MissingBusinessDefaultsTransport::respond($id, $path, $method);
            }

            \App\Services\Upstream\installMissingBusinessDefaultsTransport();
        }

        public static function respond(int $id, string $path, string $method): array
        {
            self::$requests[] = [$id, $path, $method];

            return self::$response;
        }
    }
}

namespace App\Services\Upstream {
    use App\Http\Controllers\Admin\MissingBusinessDefaultsTransport;

    function installMissingBusinessDefaultsTransport(): void
    {
        function zjmfCurl($id, $path, $data = [], $timeout = 30, $method = 'POST')
        {
            return MissingBusinessDefaultsTransport::respond($id, $path, $method);
        }
    }
}

namespace Tests\Feature {
    use App\Http\Controllers\Admin\CommonController;
    use App\Http\Controllers\Admin\ConfigMessageController;
    use App\Http\Controllers\Admin\CreditLimitController;
    use App\Http\Controllers\Admin\DownloadsController;
    use App\Http\Controllers\Admin\IndexController;
    use App\Http\Controllers\Admin\MissingBusinessDefaultsTransport;
    use App\Http\Controllers\Admin\NewsController;
    use App\Http\Controllers\Admin\ZjmfFinanceApiController;
    use App\Http\Controllers\Home\CreditLimitController as HomeCreditLimitController;
    use App\Http\LegacyRequest;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;
    use Illuminate\Testing\TestResponse;
    use Illuminate\Database\Schema\Blueprint;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use Tests\Support\ProductEditDatabase;
    use Tests\TestCase;
    use think\Request;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class AdminBusinessMissingDefaultsTest extends TestCase
    {
        use ProductEditDatabase;

        protected function setUp(): void
        {
            parent::setUp();
            $this->createProductEditTables([
                'user', 'configuration', 'clients', 'currencies', 'invoices', 'credit_limit',
                'certifi_person', 'certifi_company', 'api_user_product', 'product_groups', 'products',
                'host', 'zjmf_finance_api', 'news_type', 'plugin', 'email_templates', 'downloadcats', 'admin_log', 'activity_log',
            ]);
            // The controller's alias contract predates the legacy schema snapshot.
            // Supply that existing field only in this disposable request fixture.
            Schema::table('news_type', fn (Blueprint $table) => $table->string('alias')->default(''));
            DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
            DB::table('configuration')->insert(['setting' => 'shd_credit_limit', 'value' => '1']);
            $this->withSession(['ADMIN_ID' => 1]);
            $this->withoutExceptionHandling();
            foreach ([CommonController::class, ConfigMessageController::class, CreditLimitController::class,
                DownloadsController::class, IndexController::class, NewsController::class, ZjmfFinanceApiController::class] as $class) {
                $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
                (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
                $controller->lang = get_system_langs();
                $this->app->instance($class, $controller);
            }
        }

        public static function absentQueries(): array
        {
            return ['missing' => [''], 'empty' => ['?id='], 'unknown' => ['?id=999']];
        }

        #[DataProvider('absentQueries')]
        public function test_supplier_summary_rejects_missing_or_unknown_accounts_before_remote_calls(string $query): void
        {
            MissingBusinessDefaultsTransport::install();
            $this->getJson('/admin/zjmf_finance_api/downstream_summary'.$query)->assertOk()
                ->assertJsonPath('status', 400)->assertJsonPath('msg', '接口请求失败');
            $this->assertSame([], MissingBusinessDefaultsTransport::$requests);
        }

        public function test_supplier_free_product_editor_defaults_only_the_optional_id(): void
        {
            DB::table('product_groups')->insert(['id' => 8, 'name' => 'Available group']);
            DB::table('products')->insert(['id' => 81, 'gid' => 8, 'name' => 'Product', 'type' => 'hostingaccount']);
            DB::table('api_user_product')->insert(['id' => 21, 'uid' => 7, 'pid' => 81, 'ontrial' => 2, 'qty' => 3]);

            $this->getJson('/admin/zjmf_finance_api/freepage')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.free_product', [])->assertJsonPath('data.groups.0.products.0.id', 81);
            $this->getJson('/admin/zjmf_finance_api/freepage?id=21')->assertOk()
                ->assertJsonPath('data.free_product.ontrial', 2)->assertJsonPath('data.free_product.qty', 3);
        }

        public function test_supplier_creation_rejects_missing_and_unknown_types_without_writes(): void
        {
            MissingBusinessDefaultsTransport::install();
            foreach ([[], ['type' => 'other']] as $input) {
                $this->postJson('/admin/zjmf_finance_api', $input + ['name' => 'No supplier'])
                    ->assertOk()->assertJsonPath('status', 400);
            }
            $this->assertDatabaseEmpty('zjmf_finance_api');
            $this->assertSame([], MissingBusinessDefaultsTransport::$requests);
        }

        public function test_manual_supplier_creation_without_a_hostname_returns_an_empty_payload(): void
        {
            MissingBusinessDefaultsTransport::install();
            $this->postJson('/admin/zjmf_finance_api', ['type' => 'manual', 'name' => 'Manual fixture'])
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
            $this->assertDatabaseHas('zjmf_finance_api', ['type' => 'manual', 'name' => 'Manual fixture']);
            $this->assertDatabaseCount('zjmf_finance_api', 1);
            $this->assertSame([], MissingBusinessDefaultsTransport::$requests);
        }

        public function test_manual_supplier_summary_keeps_supplier_counts_isolated(): void
        {
            DB::table('zjmf_finance_api')->insert(['id' => 11, 'type' => 'manual']);
            DB::table('products')->insert([
                ['id' => 81, 'upper_reaches_id' => 11], ['id' => 82, 'upper_reaches_id' => 12],
            ]);
            DB::table('host')->insert([
                ['id' => 71, 'productid' => 81, 'domainstatus' => 'Active'],
                ['id' => 72, 'productid' => 81, 'domainstatus' => 'Suspended'],
                ['id' => 73, 'productid' => 82, 'domainstatus' => 'Active'],
            ]);
            $this->getJson('/admin/zjmf_finance_api/downstream_summary?id=11')->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.client.host_count', 2)
                ->assertJsonPath('data.client.active_count', 1)->assertJsonPath('data.client.agent_count', 1);
        }

        public static function upstreamResponses(): array
        {
            return ['failure' => [['status' => 400], 400, null],
                'missing status' => [[], 400, null],
                'balance' => [['status' => 200, 'data' => ['credit' => '13.55', 'currency' => ['prefix' => '¥']]], 200,
                    ['credit' => '13.55', 'currency' => ['prefix' => '¥']]]];
        }

        #[DataProvider('upstreamResponses')]
        public function test_upstream_credit_optional_id_and_response_failures_keep_the_business_contract(array $payload, int $status, ?array $data): void
        {
            MissingBusinessDefaultsTransport::install();
            MissingBusinessDefaultsTransport::$response = $payload;
            $query = $status === 200 ? '?id=11' : '';
            $response = $this->getJson('/admin/zjmf_finance_api/upstreamcredit'.$query)->assertOk()->assertJsonPath('status', $status);
            $this->assertSame([[$status === 200 ? 11 : 0, 'cart/credit', 'GET']], MissingBusinessDefaultsTransport::$requests);
            if ($data !== null) {
                $response->assertJsonPath('data', $data);
            }
        }

        public static function emptySearches(): array
        {
            return [['searchlist', 400], ['searchlist1', 200]];
        }

        #[DataProvider('emptySearches')]
        public function test_search_without_a_value_returns_the_existing_empty_result(string $path, int $status): void
        {
            $this->getJson('/admin/'.$path)->assertOk()->assertJsonPath('status', $status)->assertJsonPath('data', []);
        }

        public function test_log_switch_accepts_a_missing_type_and_preserves_explicit_values(): void
        {
            foreach (['', '?type=0', '?type=1'] as $query) {
                $this->getJson('/admin/editlog'.$query)->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', 'success');
            }
        }

        public function test_news_alias_is_required_but_the_edit_id_is_optional(): void
        {
            DB::table('news_type')->insert(['id' => 11, 'alias' => 'existing', 'title' => 'Existing']);
            $this->getJson('/admin/news/checkalias')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '别名不能为空');
            $this->getJson('/admin/news/checkalias?alias=available')->assertOk()->assertJsonPath('data', 1);
            $this->getJson('/admin/news/checkalias?alias=existing')->assertOk()->assertJsonPath('data', 0);
            $this->getJson('/admin/news/checkalias?alias=existing&id=11')->assertOk()->assertJsonPath('data', 1);
        }

        public function test_news_category_save_keeps_optional_alias_id_and_hidden_fields_optional(): void
        {
            DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'batch2_fixture']);
            $this->postJson('/admin/news/editcat', ['title' => 'Minimal category'])->assertOk()->assertJsonPath('status', 200);
            $id = DB::table('news_type')->where('title', 'Minimal category')->value('id');
            // IDs 1 and 2 are reserved by the existing category contract.
            DB::table('news_type')->where('id', $id)->update(['id' => 11]);
            $this->postJson('/admin/news/editcat', ['id' => 11, 'title' => 'Updated category'])
                ->assertOk()->assertJsonPath('status', 200);
            $this->postJson('/admin/news/editcat', ['title' => 'With alias', 'alias' => 'with-alias'])
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('news_type', ['id' => 11, 'title' => 'Updated category', 'hidden' => 0]);
            $this->assertDatabaseHas('news_type', ['title' => 'With alias', 'alias' => 'with-alias']);
        }

        public function test_sms_description_without_a_module_keeps_empty_descriptor_shapes(): void
        {
            $this->getJson('/admin/config_message/get_template_desc')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('description', '')->assertJsonPath('descriptionTemplate', ['cn' => '', 'global' => '', 'cnpro' => '']);
        }

        public function test_email_template_filter_defaults_empty_and_preserves_selected_type(): void
        {
            DB::table('email_templates')->insert(['id' => 11, 'type' => 'product', 'name' => 'Product template']);
            $this->getJson('/admin/common/get_email_tem')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('email', []);
            $this->getJson('/admin/common/get_email_tem?type=product')->assertOk()->assertJsonPath('email.0.name', 'Product template');
        }

        public function test_default_product_email_template_handles_missing_and_deleted_hosts(): void
        {
            DB::table('email_templates')->insert([
                ['id' => 11, 'type' => 'product', 'name' => '服务器开通邮件'],
                ['id' => 12, 'type' => 'product', 'name' => '云服务器开通邮件'],
            ]);
            DB::table('products')->insert(['id' => 81, 'type' => 'cloud']);
            DB::table('host')->insert(['id' => 71, 'productid' => 81]);
            foreach (['', '?hid=999'] as $query) {
                $this->getJson('/admin/email_template/emailtemplate_list'.$query)->assertOk()->assertJsonPath('status', 200)
                    ->assertJsonPath('default.id', 11);
            }
            $this->getJson('/admin/email_template/emailtemplate_list?hid=71')->assertOk()->assertJsonPath('default.id', 12);
        }

        #[DataProvider('absentQueries')]
        public function test_download_editor_rejects_absent_and_unknown_categories(string $query): void
        {
            $this->getJson('/admin/downloads/edit'.$query)->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '未找到该分类');
        }

        public function test_download_editor_still_returns_existing_category_fields(): void
        {
            DB::table('downloadcats')->insert(['id' => 11, 'name' => 'Category', 'description' => 'Existing category']);
            $this->getJson('/admin/downloads/edit?id=11')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.cats_data.name', 'Category')->assertJsonPath('data.all_cats_data.0.id', 0);
        }

        public function test_download_category_sort_supports_all_four_operations(): void
        {
            DB::table('downloadcats')->insert([
                ['id' => 11, 'name' => 'First category', 'sort' => 10],
                ['id' => 12, 'name' => 'Second category', 'sort' => 20],
            ]);

            foreach ([
                [['id' => 12, 'type' => 1], [11 => 10, 12 => 9]],
                [['id' => 12, 'type' => 2], [11 => 10, 12 => 11]],
                [['id' => 12, 'type' => 3, 'pre_id' => 11], [11 => 11, 12 => 10]],
                [['id' => 12, 'type' => 4, 'pre_id' => 11], [11 => 10, 12 => 11]],
            ] as [$payload, $expected]) {
                $this->postJson('/admin/downloads/updatesort', $payload)->assertOk()->assertJsonPath('status', 200);
                $this->assertSame($expected, DB::table('downloadcats')->orderBy('id')->pluck('sort', 'id')->all());
            }

            DB::table('downloadcats')->whereIn('id', [11, 12])->update(['sort' => 0]);
            $this->postJson('/admin/downloads/updatesort', ['id' => 12, 'type' => 3, 'pre_id' => 11])
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertSame([11 => 12, 12 => 11], DB::table('downloadcats')->orderBy('id')->pluck('sort', 'id')->all());
        }

        public function test_download_category_sort_rejects_invalid_operations_without_writing(): void
        {
            DB::table('downloadcats')->insert([
                ['id' => 11, 'name' => 'First category', 'sort' => 10],
                ['id' => 12, 'name' => 'Second category', 'sort' => 20],
            ]);

            foreach ([
                [['id' => 11], 406],
                [['id' => 11, 'type' => 5, 'pre_id' => 12], 406],
                [['id' => 'invalid', 'type' => 1], 406],
                [['id' => 11, 'type' => 3], 400],
                [['id' => 11, 'type' => 4, 'pre_id' => 999], 400],
                [['id' => 11, 'type' => 3, 'pre_id' => 11], 400],
            ] as [$payload, $status]) {
                $this->postJson('/admin/downloads/updatesort', $payload)->assertOk()->assertJsonPath('status', $status);
                $this->assertSame([11 => 10, 12 => 20], DB::table('downloadcats')->orderBy('id')->pluck('sort', 'id')->all());
            }
        }

        public static function missingClients(): array
        {
            return ['missing' => [''], 'empty' => ['?uid='], 'unknown' => ['?uid=999']];
        }

        #[DataProvider('missingClients')]
        public function test_credit_summary_rejects_a_missing_client_before_reading_financial_fields(string $query): void
        {
            $this->getJson('/admin/credit_limit'.$query)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '客户不存在');
        }

        public function test_credit_summary_keeps_existing_amounts_and_used_credit_aggregation(): void
        {
            DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'suffix' => '元']);
            DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit_limit' => '100.25', 'is_open_credit_limit' => 1, 'bill_generation_date' => 1]);
            DB::table('invoices')->insert([
                ['id' => 71, 'uid' => 7, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => '20.20', 'type' => 'host'],
                ['id' => 72, 'uid' => 7, 'status' => 'Unpaid', 'use_credit_limit' => 0, 'total' => '5.35', 'type' => 'credit_limit'],
                ['id' => 73, 'uid' => 8, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => '99.00', 'type' => 'host'],
            ]);
            $this->getJson('/admin/credit_limit?uid=7')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('user.is_open_credit_limit', 1)->assertJsonPath('user.credit_limit_used', '25.55')
                ->assertJsonPath('user.credit_limit_balance', '74.70')->assertJsonPath('user.prefix', '¥');
            $this->assertEquals('100.25', DB::table('clients')->where('id', 7)->value('credit_limit'));
        }

        public function test_admin_and_home_credit_summaries_keep_the_same_billing_date_fallback(): void
        {
            require __DIR__.'/../Fixtures/credit-summary-clock.php';

            DB::table('currencies')->insert(['id' => 1]);
            DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'bill_generation_date' => 0]);

            $this->getJson('/admin/credit_limit?uid=7')
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('user.bill_generation_date', 1)
                ->assertJsonPath('user.next_bill_generation_date', '13-1');

            $request = LegacyRequest::create('/credit_limit', 'GET');
            $request->attributes->set('uid', 7);
            $this->app->instance('request', $request);
            $controller = (new \ReflectionClass(HomeCreditLimitController::class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request($request));
            $response = $controller->index();

            TestResponse::fromBaseResponse($response)
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('user.bill_generation_date', 1)
                ->assertJsonPath('user.next_bill_generation_date', '13-1');
        }

        public function test_credit_logs_default_filters_and_pagination_without_uninitialized_captures(): void
        {
            DB::table('credit_limit')->insert(['id' => 11, 'uid' => 7, 'type' => 'Change Credit Limit', 'description' => 'Adjusted', 'handle_id' => 1]);
            $this->getJson('/admin/credit_limit/log?uid=7&order=a.id')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.0.id', 11);
        }

        public function test_business_helpers_still_require_an_admin_session(): void
        {
            session()->forget('ADMIN_ID');
            $this->getJson('/admin/common/get_email_tem')->assertOk()->assertJsonPath('status', 405);
        }
    }
}
