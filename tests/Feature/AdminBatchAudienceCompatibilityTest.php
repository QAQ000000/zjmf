<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SendMessageBatchController;
use App\Services\Notifications\Batch\AudienceQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminBatchAudienceCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'products', 'host', 'user', 'email_templates']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Scoped client', 'email' => 'scoped@example.invalid', 'phonenumber' => '', 'status' => 1, 'marketing_emails_opt_in' => 0],
            ['id' => 8, 'username' => 'Other client', 'email' => '', 'phonenumber' => '13800138000', 'status' => 1, 'marketing_emails_opt_in' => 1],
            ['id' => 9, 'username' => 'Closed client', 'email' => '', 'phonenumber' => '', 'status' => 2, 'marketing_emails_opt_in' => 0],
        ]);
        DB::table('products')->insert(['id' => 21, 'name' => 'Product', 'server_group' => 5]);
        DB::table('host')->insert([
            ['id' => 11, 'uid' => 7, 'productid' => 21, 'domain' => 'scoped.example.invalid', 'domainstatus' => 'Active'],
            ['id' => 12, 'uid' => 8, 'productid' => 21, 'domain' => 'other.example.invalid', 'domainstatus' => 'Suspended'],
        ]);
    }

    public function test_search_defaults_and_empty_filters_keep_the_authenticated_sales_scope(): void
    {
        $result = $this->controller(['client_status' => [], 'is_bind_email' => [], 'is_bind_phone' => []])->searchList();
        $data = $result->getData(true);

        $this->assertSame(200, $data['status']);
        $this->assertSame('clients', $data['send_type']);
        $this->assertSame(1, $data['client_count']);
        $this->assertSame([['id' => 7, 'username' => 'Scoped client', 'mobile' => '', 'email' => 'scoped@example.invalid']], $data['data']);

        $filtered = app(AudienceQueries::class)->searchList(['client_ids' => [8]], ['id' => 2, 'is_sale' => 1], [7]);
        $this->assertSame([], $filtered['data']);
    }

    public function test_host_selection_preserves_client_pairing_and_the_no_host_error(): void
    {
        $queries = app(AudienceQueries::class);
        $params = ['send_type' => 'clients_and_host', 'product_ids' => [21], 'domainstatus' => ['Active'], 'interface_ids' => [5]];
        $result = $queries->searchList($params, ['id' => 2, 'is_sale' => 1], [7]);

        $this->assertSame(1, $result['client_count']);
        $this->assertSame(7, $result['data'][0]['id']);
        $this->assertSame(7, $result['data'][0]['client_id']);
        $this->assertSame(11, $result['data'][0]['host_id']);
        $this->assertSame('scoped.example.invalid', $result['data'][0]['host_domain']);
        $this->assertSame('Product', $result['data'][0]['product_name']);

        $outsideScope = $queries->searchList(['send_type' => 'clients_and_host', 'domainstatus' => ['Suspended']], ['id' => 2, 'is_sale' => 1], [7]);
        $this->assertSame(200, $outsideScope['status']);
        $this->assertSame([], $outsideScope['data']);

        $noHosts = $queries->searchList(['send_type' => 'clients_and_host', 'product_ids' => [999]], ['id' => 1, 'is_sale' => 1], []);
        $this->assertSame(400, $noHosts['status']);
    }

    public function test_recipient_selection_keeps_existing_marketing_and_repeat_rules_without_sending(): void
    {
        $controller = $this->controller([]);
        $method = new ReflectionMethod($controller, 'checkFinalSendUser');
        $params = ['clients' => '7,8,8,9', 'send_type' => 'clients', 'is_market' => 1, 'repeat_sent' => 0];
        $this->assertSame('8,9', $method->invoke($controller, $params)['clients']);

        $params['is_market'] = 0;
        $this->assertSame('7,8,9', $method->invoke($controller, $params)['clients']);
        $params['repeat_sent'] = 1;
        $this->assertSame('7,8,8,9', $method->invoke($controller, $params)['clients']);

        $params = ['clients' => '7:11,8:12,9:13', 'send_type' => 'clients_and_host', 'is_market' => 1, 'repeat_sent' => 1];
        $this->assertSame('8:12,9:13,', $method->invoke($controller, $params)['clients']);
    }

    public function test_template_keyword_filter_keeps_product_and_empty_language_boundaries(): void
    {
        DB::table('email_templates')->insert([
            ['id' => 31, 'type' => 'product', 'language' => '', 'name' => 'Product target'],
            ['id' => 32, 'type' => 'product', 'language' => 'english', 'name' => 'Translated target'],
            ['id' => 33, 'type' => 'general', 'language' => '', 'name' => 'General target'],
            ['id' => 34, 'type' => 'product', 'language' => '', 'name' => 'Other product'],
        ]);

        $result = $this->controller(['keyword' => 'target'])->emailtemplateList()->getData(true);
        $this->assertSame([31], array_column($result['email_list'], 'id'));
        $this->assertSame('Product target', $result['email_list'][0]['name']);
    }

    private function controller(array $params): SendMessageBatchController
    {
        $request = Request::create('/admin/searchlist', 'POST', $params);
        $this->app->instance('request', $request);
        $controller = (new ReflectionClass(SendMessageBatchController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request($request));
        $controller->user = ['id' => 2, 'is_sale' => 1];
        $controller->str = [7];
        return $controller;
    }
}
