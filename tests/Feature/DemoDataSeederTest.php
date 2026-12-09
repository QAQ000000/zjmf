<?php

namespace Tests\Feature;

use App\Support\PasswordHashes;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DemoDataSeederTest extends TestCase
{
    private const PASSWORD = 'SyntheticDemo-2026!';
    private const ADMIN_PASSWORD = 'SyntheticInstaller-2026!';
    private string $root;
    private string $project;
    private string $databasePath;
    private string $storagePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        $this->assertStringStartsWith('5.7.', DB::selectOne('SELECT VERSION() AS version')->version);
        $this->project = base_path();
        $this->databasePath = database_path();
        $this->storagePath = storage_path();
        $this->root = sys_get_temp_dir().'/zjmf-demo-test-'.bin2hex(random_bytes(8));
        foreach (['data', 'storage/logs', 'storage/framework/views', 'storage/framework/cache/data'] as $path) {
            File::makeDirectory($this->root.'/'.$path, 0755, true);
        }
        foreach (['app', 'database', 'resources', 'public', 'composer.json'] as $entry) {
            symlink($this->project.'/'.$entry, $this->root.'/'.$entry);
        }
        $this->app->setBasePath($this->root);
        $this->app->useDatabasePath($this->databasePath);
        $this->app->useStoragePath($this->root.'/storage');
        config(['view.compiled' => $this->root.'/storage/framework/views']);
        Http::preventStrayRequests();
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->project);
        $this->app->useDatabasePath($this->databasePath);
        $this->app->useStoragePath($this->storagePath);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public static function prefixes(): array
    {
        return ['standard' => ['shd_'], 'custom' => ['demo_']];
    }

    #[DataProvider('prefixes')]
    public function test_optional_data_has_real_relationships_balanced_money_and_no_outbound_jobs(string $prefix): void
    {
        $this->install($prefix);
        $beforeConfiguration = $this->configuration();
        $beforeAdmin = (array) DB::table('user')->where('id', 1)->first();
        $manifest = $this->seedDemo()['data'];

        $this->assertSame(1, $manifest['version']);
        $this->assertCount(3, $manifest['clients']);
        $this->assertSame(3, DB::table('clients')->count());
        $this->assertSame(4, DB::table('products')->count());
        $this->assertSame(6, DB::table('invoices')->count());
        $this->assertSame(2, DB::table('ticket')->count());
        $this->assertSame($beforeAdmin, (array) DB::table('user')->where('id', 1)->first());
        $afterConfiguration = $this->configuration();
        unset($afterConfiguration[DemoSeeder::MANIFEST]);
        $this->assertSame($beforeConfiguration, $afterConfiguration);
        foreach ($manifest['clients'] as $client) {
            $stored = DB::table('clients')->where('id', $client['id'])->first();
            $this->assertSame($client['email'], $stored->email);
            $this->assertSame('bcrypt', password_get_info($stored->password)['algoName']);
            $this->assertTrue(PasswordHashes::verify(self::PASSWORD, $stored->password));
        }
        $this->assertNotSame(1, (int) DB::table('clients')->where('id', $manifest['clients']['disabled']['id'])->value('status'));
        $this->assertSame('CNY', DB::table('clients as c')->join('currencies as m', 'm.id', '=', 'c.currency')
            ->where('c.id', $manifest['clients']['cny']['id'])->value('m.code'));
        $this->assertSame('USD', DB::table('clients as c')->join('currencies as m', 'm.id', '=', 'c.currency')
            ->where('c.id', $manifest['clients']['usd']['id'])->value('m.code'));

        $this->assertRelationshipsAndMoney();
        $gateway = DB::table('plugin')->where('module', 'gateways')->where('name', 'UserCustom16')->sole();
        $this->assertSame('UserCustom16', $gateway->name);
        $this->assertFileExists(public_path('plugins/gateways/user_custom16/UserCustom16Plugin.php'));
        $this->assertSame(1, (int) $gateway->status);
        foreach (['jobs', 'laravel_jobs', 'failed_jobs', 'paid_invoice_dispatches', 'bot_deliveries'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        Http::assertNothingSent();
        $this->assertSame(1, (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS available', [$this->lockName()])->available);
    }

    public function test_repeating_seed_keeps_user_edits_new_records_passwords_and_counts(): void
    {
        $this->install();
        $first = $this->seedDemo()['data'];
        $id = $first['clients']['cny']['id'];
        $replacement = PasswordHashes::make('Edited-synthetic-password');
        DB::table('clients')->where('id', $id)->update(['username' => 'Edited by tester', 'password' => $replacement]);
        DB::table('clients')->insert(['username' => 'Later customer', 'email' => 'later@example.invalid']);
        $tables = ['clients', 'products', 'host', 'orders', 'invoices', 'accounts', 'credit', 'news_menu', 'ticket_reply'];
        $before = array_map(static fn (string $table): int => DB::table($table)->count(), $tables);

        $second = $this->seedDemo('Different-synthetic-password');

        $this->assertTrue($second['already_seeded']);
        $this->assertSame($first, $second['data']);
        $this->assertSame($before, array_map(static fn (string $table): int => DB::table($table)->count(), $tables));
        $this->assertSame($replacement, DB::table('clients')->where('id', $id)->value('password'));
        $this->assertSame('Edited by tester', DB::table('clients')->where('id', $id)->value('username'));
    }

    public function test_production_environment_rejects_command_and_direct_seeder_before_writes(): void
    {
        $this->install();
        $configuration = $this->configuration();
        $this->app->instance('env', 'production');
        $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]));
        try {
            app(DemoSeeder::class)->run(self::PASSWORD);
            $this->fail('Direct seeder bypassed environment restriction.');
        } catch (LogicException $error) {
            $this->assertStringContainsString('local', $error->getMessage());
        }
        $this->assertSame($configuration, $this->configuration());
        $this->assertSame(0, DB::table('clients')->count());
    }

    public static function occupiedTables(): array
    {
        return [
            'customer' => ['clients', ['email' => 'existing@example.invalid']],
            'product' => ['products', ['name' => 'Existing product']],
            'invoice' => ['invoices', ['type' => '', 'status' => 'Unpaid']],
        ];
    }

    #[DataProvider('occupiedTables')]
    public function test_existing_business_data_is_not_overwritten(string $table, array $row): void
    {
        $this->install();
        DB::table($table)->insert($row);
        $configuration = $this->configuration();
        $before = DB::table($table)->get()->toArray();
        $admin = (array) DB::table('user')->where('id', 1)->first();

        $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]));

        $this->assertStringContainsString('已有业务数据', Artisan::output());
        $this->assertSame($configuration, $this->configuration());
        $this->assertEquals($before, DB::table($table)->get()->toArray());
        $this->assertSame($admin, (array) DB::table('user')->where('id', 1)->first());
    }

    public function test_missing_or_invalid_password_does_not_write_data(): void
    {
        $this->install();
        $configuration = $this->configuration();
        foreach (['', 'short', str_repeat('x', 73), "invalid\0password"] as $password) {
            $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => $password, '--no-interaction' => true]));
            $this->assertSame(0, DB::table('clients')->count());
            $this->assertSame($configuration, $this->configuration());
        }
    }

    public function test_uninstalled_database_and_missing_migration_are_rejected(): void
    {
        $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]));
        $this->assertSame([], Schema::getTableListing(DB::connection()->getDatabaseName()));
        $this->install();
        DB::table('migrations')->where('id', DB::table('migrations')->max('id'))->delete();
        $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]));
        $this->assertStringContainsString('未执行的迁移', Artisan::output());
        $this->assertSame(0, DB::table('clients')->count());
    }

    public function test_second_connection_cannot_seed_while_another_process_holds_the_lock(): void
    {
        $this->install();
        $config = config('database.connections.mysql');
        $other = new PDO("mysql:host={$config['host']};port={$config['port']};dbname={$config['database']}",
            $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $lock = $this->lockName();
        $statement = $other->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$lock]);
        $this->assertSame(1, (int) $statement->fetchColumn());
        try {
            $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]));
            $this->assertStringContainsString('另一个进程', Artisan::output());
            $this->assertSame(0, DB::table('clients')->count());
        } finally {
            $other->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }

    public function test_interrupted_seed_is_not_marked_complete_and_cannot_overwrite_partial_business_rows(): void
    {
        $this->install();
        DB::unprepared("CREATE TRIGGER demo_reject_news BEFORE INSERT ON shd_news FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic seed interruption'");
        try {
            Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]);
            $this->fail('Synthetic database failure did not stop the seed.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('Synthetic seed interruption', $error->getMessage());
        }
        $this->assertGreaterThan(0, DB::table('clients')->count());
        $this->assertFalse(DB::table('configuration')->where('setting', DemoSeeder::MANIFEST)->exists());
        $this->assertSame(1, (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS available', [$this->lockName()])->available);
        $this->assertSame(1, Artisan::call('zjmf:seed-demo', ['--password' => self::PASSWORD, '--no-interaction' => true]));
        $this->assertStringContainsString('已有业务数据', Artisan::output());
    }

    private function install(string $prefix = 'shd_'): void
    {
        DB::connection()->setTablePrefix($prefix);
        $this->assertSame(0, Artisan::call('zjmf:install', ['--admin' => 'demo-installer', '--password' => self::ADMIN_PASSWORD,
            '--email' => 'installer@example.invalid', '--domain' => 'http://demo.example.invalid', '--site-name' => 'Fresh demo tests',
            '--no-interaction' => true]), Artisan::output());
        $this->assertSame(0, DB::table('clients')->count());
        $this->assertFalse(DB::table('configuration')->where('setting', DemoSeeder::MANIFEST)->exists());
    }

    private function seedDemo(string $password = self::PASSWORD): array
    {
        $status = Artisan::call('zjmf:seed-demo', ['--password' => $password, '--json' => true, '--no-interaction' => true]);
        $output = Artisan::output();
        $this->assertSame(0, $status, $output);
        $this->assertStringNotContainsString($password, $output);
        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    private function configuration(): array
    {
        return DB::table('configuration')->orderBy('setting')->pluck('value', 'setting')->all();
    }

    private function lockName(): string
    {
        return 'zjmf-demo:'.sha1(DB::connection()->getDatabaseName().'|'.DB::connection()->getTablePrefix());
    }

    private function assertRelationshipsAndMoney(): void
    {
        $hasPartial = $hasCombined = $hasEmpty = false;
        foreach (DB::table('invoices')->get() as $invoice) {
            $items = DB::table('invoice_items')->where('invoice_id', $invoice->id)->get();
            $this->assertSame($invoice->subtotal, bcadd((string) $items->sum('amount'), '0', 2));
            $this->assertSame($invoice->total, bcsub($invoice->subtotal, $invoice->credit, 2));
            $paid = DB::table('accounts')->where('invoice_id', $invoice->id)->selectRaw('COALESCE(SUM(amount_in - amount_out), 0) AS amount')->value('amount');
            $remaining = bcsub($invoice->total, (string) $paid, 2);
            if ($invoice->status === 'Paid') {
                $this->assertSame('0.00', $remaining);
                $hasCombined = $invoice->credit === '3.34' && bcadd((string) $paid, '0', 2) === '17.32';
            }
            if ($invoice->status === 'Unpaid' && bcadd((string) $paid, '0', 2) === '12.34') {
                $this->assertSame('8.32', $remaining);
                $hasPartial = true;
            }
            if ($invoice->type === '') {
                $this->assertSame('0.00', $invoice->subtotal);
                $this->assertCount(0, $items);
                $hasEmpty = true;
            }
            foreach ($items as $item) {
                $this->assertSame('host', $item->type);
                $host = DB::table('host')->where('id', $item->rel_id)->first();
                $this->assertNotNull($host);
                $this->assertSame($invoice->uid, $host->uid);
                $this->assertSame($invoice->uid, $item->uid);
            }
        }
        $this->assertTrue($hasPartial);
        $this->assertTrue($hasCombined);
        $this->assertTrue($hasEmpty);
        foreach (DB::table('orders')->get() as $order) {
            $invoice = DB::table('invoices')->where('id', $order->invoiceid)->first();
            $this->assertNotNull($invoice);
            $this->assertSame($order->uid, $invoice->uid);
            $this->assertSame($order->amount, $invoice->subtotal);
        }
        foreach (DB::table('clients')->get() as $client) {
            $balance = '0.00';
            foreach (DB::table('credit')->where('uid', $client->id)->orderBy('id')->get() as $entry) {
                $balance = $entry->operation_type === 'invoice_apply'
                    ? bcsub($balance, $entry->amount, 2)
                    : bcadd($balance, $entry->amount, 2);
                $this->assertSame($balance, $entry->balance);
            }
            $this->assertSame($client->credit, $balance);
        }
        foreach (DB::table('ticket_reply')->get() as $reply) {
            $this->assertTrue(DB::table('ticket')->where('id', $reply->tid)->exists());
        }
        foreach (DB::table('news_menu')->get() as $article) {
            $this->assertTrue(DB::table('news')->where('relid', $article->id)->exists());
            $this->assertTrue(DB::table('news_type')->where('id', $article->parent_id)->exists());
        }
        foreach (DB::table('products')->get() as $product) {
            $group = DB::table('product_groups')->where('id', $product->gid)->first();
            $this->assertNotNull($group);
            $this->assertTrue(DB::table('product_first_groups')->where('id', $group->gid)->exists());
            $this->assertSame('normal', $product->api_type);
            $this->assertSame('', $product->auto_setup);
            $this->assertSame(0, (int) $product->server_group);
        }
        foreach (DB::table('pricing')->where('type', 'product')->get() as $price) {
            $this->assertTrue(DB::table('products')->where('id', $price->relid)->exists());
            $this->assertTrue(DB::table('currencies')->where('id', $price->currency)->exists());
            $this->assertSame('-1.00', $price->quarterly);
        }
    }
}
