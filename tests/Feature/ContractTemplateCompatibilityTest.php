<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ContractController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ContractTemplateCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        foreach ([
            'contract_institutions' => 'Default company', 'contract_phonenumber' => '10086',
            'contract_email' => 'default@example.invalid', 'per_page_limit' => '50',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('product_groups')->insert([
            ['id' => 1, 'name' => 'Visible group', 'hidden' => 0],
            ['id' => 2, 'name' => 'Hidden group', 'hidden' => 1],
        ]);
        DB::table('products')->insert([
            ['id' => 11, 'gid' => 1, 'name' => 'Tier &amp; One'],
            ['id' => 12, 'gid' => 1, 'name' => 'Tier Two'],
            ['id' => 13, 'gid' => 1, 'name' => 'Unrelated product'],
            ['id' => 14, 'gid' => 1, 'name' => 'Available product'],
            ['id' => 21, 'gid' => 2, 'name' => 'Hidden product'],
        ]);
        DB::table('contract')->insert([
            'id' => 71, 'name' => 'Unrelated template', 'product_id' => '13',
            'content' => 'Keep this template', 'base' => 0, 'create_time' => 123,
        ]);

        // Keep real routes, admin.check, validation, persistence and response helpers.
        // Omit the unrelated legacy admin/edition initialization.
        $controller = (new \ReflectionClass(ContractController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(ContractController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function baseRequests(): array
    {
        return [
            'JSON omitted products' => ['json', false], 'JSON empty products' => ['json', true],
            'form omitted products' => ['form', false], 'form empty products' => ['form', true],
        ];
    }

    #[DataProvider('baseRequests')]
    public function test_base_templates_without_products_can_be_created_listed_read_and_edited(string $format, bool $includeEmptyProducts): void
    {
        $unrelated = (array) DB::table('contract')->find(71);
        $payload = $this->templatePayload();
        $payload['notes'] = 2;
        if ($includeEmptyProducts) {
            $payload['pids'] = [];
        }

        $this->saveTemplate($format, '/admin/contract/detail', $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $saved = DB::table('contract')->where('id', '<>', 71)->first();
        $this->assertNotNull($saved);
        $this->assertSame('', $saved->product_id);
        $this->assertSame('Default company', $saved->represent);
        $this->assertSame('10086', $saved->phonenumber);
        $this->assertSame('default@example.invalid', $saved->email);
        $this->assertGreaterThan(0, $saved->create_time);
        $rows = $this->listedTemplates();
        $this->assertCount(2, $rows);
        $this->assertSame('', $rows[$saved->id]['product_name']);
        $this->assertSame(0, $rows[$saved->id]['signed']);
        $this->assertSame(0, $rows[$saved->id]['sign']);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/detail/'.$saved->id)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contract.product_id', [])
            ->assertJsonPath('data.contract.base', 1)
            ->assertJsonPath('data.contract.notes', 2)
            ->assertJsonPath('data.contract.content', $payload['content']);

        $payload['name'] = 'Edited base template';
        $payload['content'] = '<p>Edited base content</p>';
        $this->saveTemplate($format, '/admin/contract/detail/'.$saved->id, $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(2, DB::table('contract')->count());
        $edited = DB::table('contract')->find($saved->id);
        $this->assertSame('', $edited->product_id);
        $this->assertSame(2, $edited->notes);
        $this->assertSame($saved->create_time, $edited->create_time);
        $this->assertGreaterThan(0, $edited->update_time);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/detail/'.$saved->id)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contract.name', 'Edited base template')
            ->assertJsonPath('data.contract.product_id', [])
            ->assertJsonPath('data.contract.content', $payload['content']);
        $this->assertSame($unrelated, (array) DB::table('contract')->find(71));
    }

    public static function formats(): array
    {
        return ['JSON' => ['json'], 'form' => ['form']];
    }

    #[DataProvider('formats')]
    public function test_product_templates_store_csv_and_keep_selected_products_available_when_editing(string $format): void
    {
        $unrelated = (array) DB::table('contract')->find(71);
        $payload = array_replace($this->templatePayload(), [
            'base' => 0, 'pids' => ['11', '12'], 'inscribe_custom' => 1,
            'represent' => 'Custom representative', 'phonenumber' => '001234',
            'email' => 'custom@example.invalid',
        ]);

        $this->saveTemplate($format, '/admin/contract/detail', $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $saved = DB::table('contract')->where('id', '<>', 71)->first();
        $this->assertNotNull($saved);
        $this->assertSame('11,12', $saved->product_id);
        $detail = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/detail/'.$saved->id)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contract.product_id', ['11', '12'])
            ->assertJsonPath('data.contract.represent', 'Custom representative')
            ->assertJsonPath('data.contract.phonenumber', '001234');
        $this->assertSame([1], array_column($detail->json('data.products'), 'id'));
        $this->assertEqualsCanonicalizing([11, 12, 14], array_column($detail->json('data.products.0.child'), 'id'));

        $payload = array_replace($payload, ['name' => 'Edited product template', 'pids' => ['12']]);
        $this->saveTemplate($format, '/admin/contract/detail/'.$saved->id, $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('12', DB::table('contract')->where('id', $saved->id)->value('product_id'));
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/detail/'.$saved->id)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contract.product_id', ['12'])
            ->assertJsonPath('data.contract.name', 'Edited product template');
        $html = $this->listedTemplates()[$saved->id]['product_name'];
        $this->assertStringContainsString('#/edit-product?id=12', $html);
        $this->assertStringNotContainsString('#/edit-product?id=11', $html);
        $this->assertSame($unrelated, (array) DB::table('contract')->find(71));
        $this->assertSame(2, DB::table('contract')->count());
    }

    #[DataProvider('formats')]
    public function test_product_selection_errors_do_not_create_or_edit_contracts(string $format): void
    {
        $before = $this->templatesSnapshot();
        $basePayload = array_replace($this->templatePayload(), ['base' => 0]);
        foreach ([
            [$basePayload, '此为非基础合同，需指定签订产品'],
            [$basePayload + ['pids' => []], '此为非基础合同，需指定签订产品'],
            [$basePayload + ['pids' => [999]], '产品不存在'],
            [$basePayload + ['pids' => '11'], '此为非基础合同，需指定签订产品'],
        ] as [$payload, $message]) {
            foreach (['/admin/contract/detail', '/admin/contract/detail/71'] as $url) {
                $this->saveTemplate($format, $url, $payload)->assertOk()
                    ->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
                $this->assertSame($before, $this->templatesSnapshot());
            }
        }
    }

    public function test_template_lists_skip_missing_products_and_keep_each_rows_links_independent(): void
    {
        DB::table('contract')->insert([
            ['id' => 72, 'name' => 'Base without products', 'product_id' => '', 'base' => 1],
            ['id' => 73, 'name' => 'Existing and deleted products', 'product_id' => '11,999', 'base' => 0],
            ['id' => 74, 'name' => 'Deleted product only', 'product_id' => '999', 'base' => 0],
            ['id' => 75, 'name' => 'Different product', 'product_id' => '12', 'base' => 0],
        ]);
        DB::table('contract_pdf')->insert([
            ['contract_id' => 73, 'status' => 1], ['contract_id' => 73, 'status' => 3],
            ['contract_id' => 73, 'status' => 2], ['contract_id' => 73, 'status' => 0],
        ]);

        $rows = $this->listedTemplates();

        $this->assertCount(5, $rows);
        $this->assertSame('', $rows[72]['product_name']);
        $this->assertSame('', $rows[74]['product_name']);
        $this->assertStringContainsString('#/edit-product?id=11', $rows[73]['product_name']);
        $this->assertStringContainsString('Tier & One', $rows[73]['product_name']);
        $this->assertStringNotContainsString('999', $rows[73]['product_name']);
        $this->assertSame(1, substr_count($rows[73]['product_name'], '<a '));
        $this->assertSame(2, $rows[73]['signed']);
        $this->assertSame(1, $rows[73]['sign']);
        $this->assertSame(1, substr_count($rows[75]['product_name'], '<a '));
        $this->assertStringContainsString('#/edit-product?id=12', $rows[75]['product_name']);
        $this->assertStringNotContainsString('Tier & One', $rows[75]['product_name']);
    }

    public function test_detail_decodes_one_layer_of_strings_without_changing_numeric_fields(): void
    {
        DB::table('contract')->insert([
            'id' => 72, 'name' => 'Encoded &amp; &quot;Template&quot;', 'product_id' => '',
            'content' => '&lt;p&gt;A &amp;amp; B&lt;/p&gt;', 'remark' => 'One &amp;amp; two',
            'represent' => 'Company &amp; Co', 'phonenumber' => '001234',
            'base' => 1, 'status' => 1, 'force' => 0, 'notes' => 2, 'suspended' => 7,
            'inscribe_custom' => 1, 'create_time' => 123, 'update_time' => 45,
        ]);
        $before = $this->templatesSnapshot();

        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/detail/72')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contract.name', 'Encoded & "Template"')
            ->assertJsonPath('data.contract.content', '<p>A &amp; B</p>')
            ->assertJsonPath('data.contract.remark', 'One &amp; two')
            ->assertJsonPath('data.contract.represent', 'Company & Co')
            ->assertJsonPath('data.contract.phonenumber', '001234')
            ->assertJsonPath('data.contract.product_id', []);
        foreach (['id' => 72, 'base' => 1, 'status' => 1, 'force' => 0, 'notes' => 2,
            'suspended' => 7, 'create_time' => 123, 'update_time' => 45] as $field => $value) {
            $this->assertSame($value, $response->json('data.contract.'.$field), $field);
        }
        $this->assertSame($before, $this->templatesSnapshot());
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/detail/999')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '合同不存在');
    }

    public function test_template_routes_require_an_admin_session(): void
    {
        $before = $this->templatesSnapshot();
        foreach (['/admin/contract/detail/71', '/admin/contract/tpl'] as $url) {
            $this->getJson($url.'?admin_id=1&uid=1')->assertOk()->assertJsonPath('status', 405);
        }
        $this->postJson('/admin/contract/detail', $this->templatePayload() + ['admin_id' => 1, 'uid' => 1])
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, $this->templatesSnapshot());
    }

    private function templatePayload(): array
    {
        return [
            'name' => 'Synthetic template', 'status' => 1, 'force' => 0, 'notes' => 0,
            'suspended' => 0, 'suspended_type' => 'suspended', 'remark' => 'Synthetic remark',
            'content' => '<p>Synthetic contract</p>', 'inscribe_custom' => 0, 'base' => 1,
            'is_post' => 0, 'nocheck' => 0,
        ];
    }

    private function saveTemplate(string $format, string $url, array $payload): TestResponse
    {
        $this->withSession(['ADMIN_ID' => 1]);
        if ($format === 'json') {
            return $this->postJson($url, $payload);
        }
        // Empty arrays disappear from the actual URL-encoded form sent by the SPA.
        parse_str(http_build_query($payload), $formPayload);
        return $this->post($url, $formPayload, ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    private function listedTemplates(): array
    {
        $response = $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/contract/tpl?page=1&limit=50&order=id&sort=ASC')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertCount($response->json('data.total'), $response->json('data.contracts'));
        return array_column($response->json('data.contracts'), null, 'id');
    }

    private function templatesSnapshot(): array
    {
        return DB::table('contract')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function createTables(): void
    {
        Schema::create('contract', function (Blueprint $table) {
            $table->increments('id');
            foreach (['name', 'product_id', 'represent', 'phonenumber', 'suspended_type', 'remark', 'email'] as $column) {
                $table->string($column)->default('');
            }
            $table->text('content')->default('');
            foreach (['status', 'force', 'notes', 'suspended', 'is_post', 'nocheck', 'inscribe_custom', 'base', 'create_time', 'update_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->integer('hidden')->default(0);
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->string('name');
        });
        Schema::create('contract_pdf', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('contract_id');
            $table->integer('status');
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
    }
}
