<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Customfield;
use App\Models\Download;
use App\Models\Downloadcat;
use App\Models\Host;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\SeniorConf;
use App\Models\Server;
use App\Models\SystemLog;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class NativeEloquentModelsTest extends TestCase
{
    use ProductEditDatabase;

    public function test_core_models_use_eloquent_and_keep_their_legacy_table_and_class_names(): void
    {
        $models = [
            Client::class => ['clients', 'ClientsModel'],
            Customfield::class => ['customfields', 'CustomfieldsModel'],
            Download::class => ['downloads', 'DownloadsModel'],
            Downloadcat::class => ['downloadcats', 'DownloadcatModel'],
            Host::class => ['host', 'HostModel'],
            Product::class => ['products', 'ProductModel'],
            PromoCode::class => ['promo_code', 'PromoCodeModel'],
            SeniorConf::class => ['senior_conf', 'SeniorConfModel'],
            Server::class => ['servers', 'ServersModel'],
            SystemLog::class => ['system_log', 'SystemLogModel'],
            Ticket::class => ['ticket', 'TicketModel'],
        ];

        foreach ($models as $class => [$table, $shortName]) {
            $legacyClass = 'app\\common\\model\\'.$shortName;
            $model = new $legacyClass;

            $this->assertSame($class, $model::class);
            $this->assertSame(Model::class, get_parent_class($model));
            $this->assertSame($table, $model->getTable());
            $this->assertSame('id', $model->getKeyName());
            $this->assertFalse($model->usesTimestamps());
            $this->assertSame(['id'], $model->getGuarded());
        }
    }

    public function test_native_model_writes_keep_empty_strings_without_laravel_timestamp_columns(): void
    {
        DB::connection()->setTablePrefix('shd_');
        Schema::create('clients', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->string('email');
        });

        $client = Client::query()->create(['username' => 'New client', 'email' => '']);
        $this->assertSame('', $client->fresh()->email);
        $client->update(['username' => 'Edited client']);

        $this->assertSame([
            'id' => $client->id,
            'username' => 'Edited client',
            'email' => '',
        ], Client::query()->findOrFail($client->id)->toArray());
        $this->assertTrue($client->delete());
        $this->assertNull(Client::query()->find($client->id));
    }

    public function test_product_option_prices_keep_array_order_and_unpriced_choices_under_a_prefix(): void
    {
        $tables = ['product_config_links', 'product_config_options', 'product_config_options_sub', 'pricing'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');

        DB::table('product_config_links')->insert(['pid' => 1, 'gid' => 2]);
        DB::table('product_config_options')->insert(['id' => 3, 'gid' => 2, 'hidden' => 0]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 4, 'config_id' => 3, 'option_name' => 'Priced', 'sort_order' => 2],
            ['id' => 5, 'config_id' => 3, 'option_name' => 'Unpriced', 'sort_order' => 1],
        ]);
        DB::table('pricing')->insert([
            ['type' => 'configoptions', 'relid' => 4, 'currency' => 1, 'monthly' => 6, 'msetupfee' => 2],
            ['type' => 'configoptions', 'relid' => 5, 'currency' => 2, 'monthly' => 7, 'msetupfee' => 3],
            ['type' => 'product', 'relid' => 5, 'currency' => 1, 'monthly' => 8, 'msetupfee' => 4],
        ]);

        $product = new \app\common\model\ProductModel;
        $options = $product->getConfigOptionsPrice(1, 1, ['monthly', 'msetupfee']);

        $this->assertSame([3], array_column($options, 'id'));
        $this->assertSame([5, 4], array_keys($options[0]['sub']));
        $this->assertSame(['Unpriced', 'Priced'], array_column($options[0]['sub'], 'option_name'));
        $this->assertSame([null, 6], array_column($options[0]['sub'], 'price_cycle'));
        $this->assertSame([null, 2], array_column($options[0]['sub'], 'price_setup'));
        $this->assertSame([null, null], array_column($product->getConfigOptionsPrice(1)[0]['sub'], 'price_cycle'));
        $this->assertSame([], $product->getConfigOptionsPrice(2, 1, ['monthly', 'msetupfee']));
    }

    public function test_plugin_model_alias_keeps_the_provisioning_array_and_saved_binding(): void
    {
        $tables = ['host', 'products', 'servers', 'clients', 'customfields', 'customfieldsvalues',
            'host_config_options', 'product_config_options', 'product_config_options_sub'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        Schema::table('host', static function (Blueprint $table): void {
            $table->string('binding_api_type')->default('');
        });

        DB::table('clients')->insert(['id' => 7, 'username' => 'Provisioning client']);
        DB::table('products')->insert(['id' => 8, 'api_type' => 'normal']);
        DB::table('servers')->insert(['id' => 9, 'type' => 'nokvm', 'secure' => 1]);
        DB::table('host')->insert(['id' => 10, 'productid' => 8, 'uid' => 7, 'serverid' => 9, 'binding_api_type' => 'zjmf_api']);
        DB::table('customfields')->insert(['id' => 11, 'relid' => 8, 'type' => 'product', 'fieldname' => 'Virtual server']);
        DB::table('customfieldsvalues')->insert([
            ['fieldid' => 11, 'relid' => 10, 'value' => 'remote-10'],
            ['fieldid' => 11, 'relid' => 20, 'value' => 'remote-20'],
        ]);
        DB::table('product_config_options')->insert(['id' => 12, 'option_name' => 'flow_limit|Traffic', 'option_type' => 4, 'upgrade' => 1]);
        DB::table('host_config_options')->insert(['relid' => 10, 'configid' => 12, 'qty' => 60]);

        $model = new \app\common\model\HostModel;
        $params = $model->getProvisionParams(10);

        $this->assertSame(10, $params['hostid']);
        $this->assertSame('zjmf_api', $params['api_type']);
        $this->assertSame('nokvm', $params['module_type']);
        $this->assertSame('https', $params['server_http_prefix']);
        $this->assertSame('Provisioning client', $params['user_info']['username']);
        $this->assertSame(['Virtual server' => 'remote-10'], $params['customfields']);
        $this->assertSame(['flow_limit' => 60], $params['configoptions']);
        $this->assertSame(['flow_limit' => 60], $params['configoptions_upgrade']);
        $this->assertTrue($model->isZjmfApi(10));
        $this->assertSame([], $model->getProvisionParams(99));
    }
}
