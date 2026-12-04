<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CreditController;
use App\Http\Controllers\Admin\CreditLimitController;
use App\Http\Controllers\Admin\LogRecordController;
use App\Http\Controllers\Home\SystemMessageController;
use App\Http\Controllers\OpenApi\MessageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AttachmentAndCreditDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'currencies', 'system_message', 'credit', 'user']);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Client', 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
    }

    public static function messageActions(): array
    {
        return [
            'admin' => [LogRecordController::class, 'getSystemMessageLog', 'data.list'],
            'home' => [SystemMessageController::class, 'getMessageList', 'data.list'],
            'OpenAPI' => [MessageController::class, 'message', 'data.message'],
        ];
    }

    #[DataProvider('messageActions')]
    public function test_message_attachment_names_keep_encoded_and_absent_segments(string $class, string $method, string $list): void
    {
        config(['system_message_url' => '/fixture-attachments/']);
        DB::table('system_message')->insert([
            ['id' => 1, 'uid' => 9, 'type' => 3, 'content' => '', 'attachment' => 'stored^named.txt,plain.txt,,empty^,stored^0,stored^part^end'],
            ['id' => 2, 'uid' => 9, 'type' => 3, 'content' => '', 'attachment' => ''],
            ['id' => 3, 'uid' => 9, 'type' => 2, 'content' => '', 'attachment' => 'other^example.txt'],
        ]);
        $this->requestFor('https://fixture.example/messages');
        $request = new ThinkRequest();
        $response = $this->controller($class)->{$method}($request)->getData(true);
        $this->assertSame(200, $response['status']);
        $items = array_column(data_get($response, $list), null, 'id');
        $this->assertSame(['named.txt', null, null, '', '0', 'part'], array_column($items[1]['attachment'], 'name'));
        $this->assertSame('https://fixture.example/fixture-attachments/plain.txt', $items[1]['attachment'][1]['path']);
        $this->assertSame('https://fixture.example/fixture-attachments/', $items[1]['attachment'][2]['path']);
        if ($class === MessageController::class) {
            $this->assertSame('on_site_news', $items[1]['type']);
            $this->assertSame([], $items[2]['attachment']);
        } else {
            $this->assertSame('', $items[2]['attachment']);
        }
        if ($class !== LogRecordController::class) {
            $this->assertSame([], $items[3]['attachment']);
        } else {
            $this->assertSame('example.txt', $items[3]['attachment'][0]['name']);
        }
    }

    public function test_credit_entries_only_link_invoice_descriptions_with_a_match(): void
    {
        DB::table('credit')->insert([
            ['id' => 1, 'uid' => 9, 'description' => 'Credit Applied to Invoice #37'],
            ['id' => 2, 'uid' => 9, 'description' => 'Credit Applied to Invoice'],
            ['id' => 3, 'uid' => 9, 'description' => 'Manual Invoice adjustment'],
            ['id' => 4, 'uid' => 9, 'description' => 'Invoice #38'],
        ]);
        $this->requestFor('https://fixture.example/admin/credit?uid=9');
        $controller = $this->controller(CreditController::class);
        $controller->user = ['id' => 1];
        $response = $controller->index()->getData(true);

        $this->assertSame(200, $response['status']);
        $entries = array_column($response['data'], 'description', 'id');
        $this->assertStringContainsString('href="#/bill-detail?id=37&uid=9"', $entries[1]);
        $this->assertStringStartsWith('应用余额至账单 #', $entries[1]);
        $this->assertSame('应用余额至账单', $entries[2]);
        $this->assertSame('Manual Invoice adjustment', $entries[3]);
        $this->assertSame('Invoice #38', $entries[4]);
    }

    public function test_credit_month_and_legacy_year_only_boundaries_keep_missing_ranges_optional(): void
    {
        $controller = $this->controller(CreditLimitController::class);
        $defaults = [['i.is_delete', '=', 0], ['i.delete_time', '=', 0]];
        $this->assertSame($defaults, $controller->get_search([]));
        $this->assertSame([
            ...$defaults,
            ['i.create_time', '>=', 10], ['i.create_time', '<=', 20],
            ['i.due_time', '>=', 30],
            ['i.due_time', '>=', mktime(0, 0, 0, 12, 1, 2026)],
            ['i.due_time', '<=', mktime(0, 0, 0, 1, 1, 2027) - 1],
            ['i.paid_time', '<=', 50],
        ], $controller->get_search([
            'create_time' => [10, 20], 'due_time' => [30], 'paid_time' => [1 => 50], 'date' => '2026-12',
        ]));
        $this->assertSame([
            ...$defaults,
            ['i.due_time', '>=', mktime(0, 0, 0, 12, 1, 2025)],
            ['i.due_time', '<=', mktime(0, 0, 0, 1, 1, 2026) - 1],
        ], $controller->get_search(['date' => '2026', 'create_time' => [], 'paid_time' => null]));
    }

    private function requestFor(string $url): void
    {
        $request = Request::create($url, 'GET');
        $request->attributes->set('uid', 9);
        $this->app->instance('request', $request);
    }

    private function controller(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        return $controller;
    }
}
