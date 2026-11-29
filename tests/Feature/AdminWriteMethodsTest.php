<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class AdminWriteMethodsTest extends TestCase
{
    use ProductEditDatabase;

    public static function writeRoutes(): iterable
    {
        yield 'create market token' => ['POST', 'app_store/set_token'];
        yield 'logout' => ['POST', 'logout'];
        yield 'disable administrator' => ['POST', 'ban/17'];
        yield 'enable administrator' => ['POST', 'cancelBan/17'];
        yield 'assign salesperson' => ['POST', 'bind_sale'];
        yield 'change customer status' => ['POST', 'close_client/17'];
        yield 'delete customer' => ['DELETE', 'delete_client/17'];
        yield 'impersonate customer' => ['POST', 'login_by_user/17'];
        yield 'delete cancellation reason' => ['DELETE', 'del_reason'];
        yield 'clear cache' => ['POST', 'clear_cache'];
        yield 'delete server' => ['DELETE', 'delete_servers/17'];
        yield 'delete server group' => ['DELETE', 'delete_server_groups/17'];
        yield 'test server connection' => ['POST', 'server_test_link/17'];
        yield 'delete configuration option value' => ['DELETE', 'options/delete_sub_options/17'];
        yield 'delete configuration option' => ['DELETE', 'options/delete_options/17'];
        yield 'delete configuration option group' => ['DELETE', 'options/delete_groups/17'];
        yield 'delete currency' => ['DELETE', 'currency/delete_currency/17'];
        yield 'update exchange rates' => ['POST', 'currency/update_rate'];
        yield 'change default currency' => ['POST', 'currency/default_currency/17'];
        yield 'update prices' => ['POST', 'currency/update_price'];
        yield 'register admin actions' => ['POST', 'email_template/send_email'];
        yield 'delete email template' => ['DELETE', 'email_template/delete_template/17'];
        yield 'delete knowledge base article' => ['DELETE', 'knowledge_base/delete_article/17'];
        yield 'delete knowledge base category' => ['DELETE', 'knowledge_base/delete_category/17'];
        yield 'save affiliate settings' => ['POST', 'config_general/postaffiliate'];
        yield 'create affiliate tier' => ['POST', 'aff/add_affladder'];
        yield 'edit affiliate tier' => ['POST', 'aff/edit_affladder'];
        yield 'delete affiliate tier' => ['DELETE', 'aff/del_affladder'];
        yield 'reorder navigation groups' => ['POST', 'config_general/navgrouporder'];
        yield 'delete certification attachment' => ['DELETE', 'config_certifi/authorDel'];
        yield 'refresh message template status' => ['POST', 'config_message/update_tem_status'];
        yield 'delete message template' => ['DELETE', 'config_message/delete_template'];
        yield 'delete customer care rule' => ['DELETE', 'client_care/delete_care/17'];
        yield 'delete product' => ['DELETE', 'del_product'];
        yield 'delete product group' => ['DELETE', 'del_product_group'];
        yield 'delete top-level product group' => ['DELETE', 'del_product_first_group'];
        yield 'edit product stock' => ['POST', 'edit_stock'];
        yield 'create customer product group' => ['POST', 'product/add_productgroup'];
        yield 'edit customer product group' => ['POST', 'product/edit_productgroup'];
        yield 'delete customer product group' => ['DELETE', 'product/del_productgroup'];
        yield 'edit customer product discount' => ['POST', 'product/edit_userproductgroup'];
        yield 'add ticket custom field' => ['POST', 'add_ticket_custom_param'];
        yield 'edit ticket custom field' => ['POST', 'edit_ticket_custom_param'];
        yield 'delete ticket custom field' => ['DELETE', 'del_ticket_custom_param'];
        yield 'delete canned reply category' => ['DELETE', 'delete_ticket_prereply_category/17'];
        yield 'accept order' => ['POST', 'order/check'];
        yield 'cancel order' => ['POST', 'order/cancel'];
        yield 'mark invoice paid' => ['POST', 'invoice/paid'];
        yield 'mark invoice unpaid' => ['POST', 'invoice/unpaid'];
        yield 'cancel invoice' => ['POST', 'invoice/cancelled'];
        yield 'duplicate invoice' => ['POST', 'invoice/duplicate'];
        yield 'delete user download' => ['DELETE', 'downloads/userfile'];
        yield 'refresh physical server status' => ['POST', 'dcim/server/17/status'];
        yield 'consume physical server launcher file' => ['POST', 'dcim/download'];
        yield 'delete sales group' => ['DELETE', 'sale/del_salegroup'];
        yield 'delete sales tier' => ['DELETE', 'sale/del_saleladder'];
        yield 'create sales group' => ['POST', 'sale/add_salegroup'];
        yield 'edit sales group' => ['POST', 'sale/edit_salegroup'];
        yield 'refresh cloud server statuses' => ['POST', 'dcimcloud/server/status'];
        yield 'refresh cloud server status' => ['POST', 'dcimcloud/server/17/status'];
        yield 'refresh IPMI status' => ['POST', 'upper/ipmi/status'];
        yield 'refresh upstream physical server status' => ['POST', 'upper/dcim_client/status'];
        yield 'refresh upstream finance API' => ['POST', 'zjmf_finance_api/17/status'];
        yield 'send batch message' => ['POST', 'sendmessage_post'];
        yield 'delete knowledge link' => ['DELETE', 'link_knowledge/delete'];
        yield 'run cron' => ['POST', 'cron/exec'];
        yield 'create resource token' => ['POST', 'agent/token'];
        yield 'add custom content field' => ['POST', 'news/addCustomParam'];
        yield 'add custom content field alias' => ['POST', 'news/addcustomparam'];
        yield 'delete custom content field' => ['DELETE', 'news/delCustomParam'];
        yield 'delete custom content field alias' => ['DELETE', 'news/delcustomparam'];
        yield 'edit custom content field' => ['POST', 'news/updateCustomParam'];
        yield 'edit custom content field alias' => ['POST', 'news/updatecustomparam'];
    }

    #[DataProvider('writeRoutes')]
    public function test_admin_mutations_are_only_routable_with_their_write_method(string $method, string $path): void
    {
        $path = '/admin/'.$path;
        $router = $this->app['router'];
        $routes = $router->getRoutes();
        $action = $routes->match(Request::create($path, $method));
        $this->assertContains('admin.check', $action->gatherMiddleware());
        $this->assertSame([$method], $action->methods());

        $compiled = $routes->toCompiledRouteCollection($router, $this->app);
        foreach ([$routes, $compiled] as $collection) {
            foreach (['GET', 'HEAD'] as $readMethod) {
                try {
                    $collection->match(Request::create($path, $readMethod));
                    $this->fail("$readMethod $path must not route to a controller");
                } catch (MethodNotAllowedHttpException $exception) {
                    $this->assertContains($method, explode(', ', $exception->getHeaders()['Allow']));
                }
            }
        }
    }

    public function test_listing_ticket_forwarding_rules_only_repairs_links_on_post(): void
    {
        $this->createProductEditTables(['option', 'configuration', 'user', 'role_user', 'user_token', 'products']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        Schema::create('ticket_deliver', static function (Blueprint $table): void {
            $table->id();
            $table->integer('is_open_auto_reply')->default(0);
            $table->string('bz')->default('');
            $table->string('mask_keywords')->default('');
        });
        Schema::create('ticket_department', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('ticket_deliver_department', static function (Blueprint $table): void {
            $table->id();
            $table->integer('tdid');
            $table->integer('dptid');
        });
        Schema::create('ticket_deliver_products', static function (Blueprint $table): void {
            $table->id();
            $table->integer('tdid');
            $table->integer('pid');
        });
        DB::table('ticket_deliver')->insert(['id' => 17]);
        DB::table('ticket_department')->insert(['id' => 3, 'name' => 'Support']);
        DB::table('ticket_deliver_department')->insert([
            ['tdid' => 17, 'dptid' => 3],
            ['tdid' => 17, 'dptid' => 9],
        ]);
        DB::table('ticket_deliver_products')->insert(['tdid' => 17, 'pid' => 99]);

        $route = '/admin/list_ticket_deliver';
        $read = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson($route)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.departments', [['id' => 3, 'name' => 'Support']])
            ->assertJsonPath('data.0.products', []);
        $this->assertDatabaseHas('ticket_deliver_department', ['dptid' => 9]);
        $this->assertDatabaseHas('ticket_deliver_products', ['pid' => 99]);

        $this->postJson($route)->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', $read->json('data'));
        $this->assertDatabaseHas('ticket_deliver_department', ['dptid' => 3]);
        $this->assertDatabaseMissing('ticket_deliver_department', ['dptid' => 9]);
        $this->assertDatabaseMissing('ticket_deliver_products', ['pid' => 99]);
    }
}
