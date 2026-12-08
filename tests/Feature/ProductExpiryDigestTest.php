<?php

namespace Tests\Feature;

use App\Services\Notifications\Email\ProductExpiryDigest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use mail\digestfixture\DigestfixturePlugin;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ProductExpiryDigestTest extends TestCase
{
    use ProductEditDatabase;

    private int $due;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables(['configuration', 'clients', 'products', 'host', 'cancel_requests',
            'email_templates', 'invoices', 'invoice_items', 'email_log', 'plugin']);
        require_once __DIR__.'/../Fixtures/ProductExpiryMailDriver.php';
        DigestfixturePlugin::$sent = [];
        DigestfixturePlugin::$accept = true;
        $this->due = strtotime('+7 days');
        foreach (['language' => 'zh-cn', 'email_operator' => 'Digestfixture', 'company_name' => 'Fixture',
            'system_url' => 'https://panel.example.test', 'domain' => 'https://panel.example.test',
            'shd_allow_email_send_queue' => '0'] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('plugin')->insert(['name' => 'Digestfixture', 'module' => 'mail', 'status' => 1, 'config' => '{}']);
        foreach ([1, 2] as $uid) DB::table('clients')->insert(['id' => $uid, 'username' => 'Client '.$uid, 'email' => "client{$uid}@example.test"]);
        DB::table('products')->insert(['id' => 1, 'name' => 'Product <script>bad</script>']);
        foreach (ProductExpiryDigest::SOURCES as $name) {
            DB::table('email_templates')->insert(['type' => 'invoice', 'name' => $name, 'disabled' => 0, 'language' => '',
                'subject' => 'Original subject', 'message' => 'Original message']);
        }
        $this->migration()->up();
        $this->withoutExceptionHandling();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_08_000001_add_product_expiry_digest_template.php');
    }

    private function host(int $id, int $uid = 1, array $extra = []): array
    {
        DB::table('host')->insert($extra + ['id' => $id, 'uid' => $uid, 'productid' => 1, 'domain' => 'host-'.$id,
            'dedicatedip' => '192.0.2.'.($id % 255), 'domainstatus' => 'Active', 'billingcycle' => 'monthly', 'nextduedate' => $this->due]);

        return ['id' => $id, 'uid' => $uid, 'nextduedate' => $this->due];
    }

    private function dispatch(array $first = [], array $second = []): array
    {
        $results = [];
        app(ProductExpiryDigest::class)->dispatch($first, $second, function ($uid, $count, $sent) use (&$results): void {
            $results[$uid] = [$count, $sent];
        });

        return $results;
    }

    public function test_one_hundred_hosts_send_one_real_mail_per_customer_without_truncation_or_cross_customer_leaks(): void
    {
        $hosts = [];
        for ($id = 1; $id <= 100; $id++) $hosts[] = $this->host($id);
        $hosts[] = $this->host(101, 2);
        $results = $this->dispatch(second: $hosts);
        $this->assertSame([100, true], $results[1]);
        $this->assertCount(2, DigestfixturePlugin::$sent);
        [$first, $other] = DigestfixturePlugin::$sent;
        $this->assertSame('client1@example.test', $first['email']);
        $this->assertSame('Fixture - 100 台机器到期提醒', $first['subject']);
        for ($id = 1; $id <= 100; $id++) $this->assertStringContainsString('/servicedetail?id='.$id.'"', $first['content']);
        $this->assertStringNotContainsString('/servicedetail?id=101"', $first['content']);
        $this->assertStringNotContainsString('<script>', $first['content']);
        $this->assertStringContainsString('&lt;script&gt;', $first['content']);
        $this->assertStringContainsString(date('Y-m-d H:i:s', $this->due), $first['content']);
        $this->assertStringNotContainsString('/servicedetail?id=1"', $other['content']);
        $this->assertSame([1, 2], DB::table('email_log')->orderBy('id')->pluck('uid')->all());
        $this->assertSame(2, DB::table('email_log')->where('status', 1)->count());
    }

    public function test_first_and_second_stages_merge_and_the_same_host_appears_once(): void
    {
        $first = $this->host(1);
        DB::table('invoices')->insert(['id' => 11, 'uid' => 1, 'type' => 'renew', 'status' => 'Unpaid', 'due_time' => $this->due]);
        $this->dispatch([['uid' => 1, 'host_id' => 1, 'expected_due' => $this->due, 'invoice_id' => 11]], [$first, $this->host(2)]);
        $this->assertCount(1, DigestfixturePlugin::$sent);
        $this->assertSame(1, substr_count(DigestfixturePlugin::$sent[0]['content'], '/servicedetail?id=1"'));
        $this->assertStringContainsString('2 台机器', DigestfixturePlugin::$sent[0]['subject']);
    }

    public function test_queued_delivery_rechecks_current_hosts_and_keeps_the_original_candidate_members(): void
    {
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id(); $table->string('queue')->index(); $table->longText('payload');
            $table->unsignedTinyInteger('attempts'); $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at'); $table->unsignedInteger('created_at');
        });
        config(['queue.default' => 'database', 'queue.connections.database.table' => 'jobs']);
        updateConfiguration('shd_allow_email_send_queue', 1);
        $hosts = [];
        for ($id = 1; $id <= 8; $id++) $hosts[] = $this->host($id);
        $this->dispatch(second: $hosts);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertCount(0, DigestfixturePlugin::$sent);
        DB::table('host')->where('id', 2)->update(['nextduedate' => $this->due + 86400]);
        DB::table('host')->where('id', 3)->update(['uid' => 2]);
        DB::table('host')->where('id', 4)->update(['domainstatus' => 'Deleted']);
        DB::table('host')->where('id', 5)->update(['billingcycle' => 'free']);
        DB::table('cancel_requests')->insert(['relid' => 6, 'delete_time' => 0]);
        DB::table('cancel_requests')->insert(['relid' => 7, 'delete_time' => 1]);
        DB::table('host')->where('id', 8)->delete();
        $this->host(9);
        $this->app->make('queue.worker')->runNextJob('database', 'default', new WorkerOptions(sleep: 0, maxTries: 1));
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertCount(1, DigestfixturePlugin::$sent);
        $body = DigestfixturePlugin::$sent[0]['content'];
        foreach ([1, 7] as $id) $this->assertStringContainsString('/servicedetail?id='.$id.'"', $body);
        foreach ([2, 3, 4, 5, 6, 8, 9] as $id) $this->assertStringNotContainsString('/servicedetail?id='.$id.'"', $body);
        $this->assertStringContainsString('2 台机器', DigestfixturePlugin::$sent[0]['subject']);
    }

    public function test_disabled_sources_digest_and_missing_email_do_not_send(): void
    {
        $host = $this->host(1);
        DB::table('email_templates')->where('name', ProductExpiryDigest::SOURCES[2])->update(['disabled' => 1]);
        $this->dispatch(second: [$host]);
        $this->assertCount(0, DigestfixturePlugin::$sent);
        DB::table('email_templates')->where('name', ProductExpiryDigest::SOURCES[2])->update(['disabled' => 0]);
        DB::table('email_templates')->where('name', ProductExpiryDigest::NAME)->update(['disabled' => 1]);
        $this->dispatch(second: [$host]);
        $this->assertCount(0, DigestfixturePlugin::$sent);
        DB::table('email_templates')->where('name', ProductExpiryDigest::NAME)->update(['disabled' => 0]);
        DB::table('clients')->where('id', 1)->update(['email' => '']);
        $this->dispatch(second: [$host]);
        $this->assertCount(0, DigestfixturePlugin::$sent);
    }

    public function test_paid_or_changed_first_renewal_is_suppressed_and_provider_failure_is_logged(): void
    {
        $this->host(1);
        DB::table('invoices')->insert(['id' => 11, 'uid' => 1, 'type' => 'renew', 'status' => 'Paid', 'due_time' => $this->due]);
        $first = [['uid' => 1, 'host_id' => 1, 'expected_due' => $this->due, 'invoice_id' => 11]];
        $this->dispatch($first);
        $this->assertCount(0, DigestfixturePlugin::$sent);
        DB::table('invoices')->where('id', 11)->update(['status' => 'Unpaid']);
        DigestfixturePlugin::$accept = false;
        $this->assertSame([1, false], $this->dispatch($first)[1]);
        $this->assertSame(1, DB::table('email_log')->where('status', 0)->count());
    }

    public function test_real_cron_creates_renewals_then_sends_one_digest_instead_of_both_per_host_stages(): void
    {
        $this->createProductEditTables(['orders', 'renew_cycle', 'accounts', 'credit', 'activity_log', 'user', 'admin_log', 'run_croning']);
        updateConfiguration('cookie_clientarea_nmae', 'digest-fixture');
        DB::table('products')->where('id', 1)->update(['pay_type' => '{}']);
        foreach ([1, 2] as $id) $this->host($id, 1, ['amount' => '20.66']);
        $this->host(3, 2, ['amount' => '10.34']);
        (new \app\admin\command\Cron())->invoice([
            'cron_invoice_recharge_delete' => 0, 'cron_invoice_recharge_delete_time' => 7,
            'cron_invoice_create_default_days' => 7, 'cron_invoice_pay_email' => 1, 'cron_invoice_unpaid_email' => 7,
            'cron_invoice_first_overdue_email' => 0, 'cron_invoice_second_overdue_email' => 0,
            'cron_invoice_third_overdue_email' => 0,
        ]);
        $this->assertSame(3, DB::table('invoices')->where('type', 'renew')->where('is_cron', 1)->count());
        $this->assertSame(3, DB::table('invoice_items')->where('type', 'renew')->count());
        $this->assertCount(2, DigestfixturePlugin::$sent);
        $this->assertSame(['Fixture - 2 台机器到期提醒', 'Fixture - 1 台机器到期提醒'], array_column(DigestfixturePlugin::$sent, 'subject'));
        $this->assertSame(2, DB::table('email_log')->count());
        $this->assertSame(2, DB::table('run_croning')->where('cron_type', 12)->count());
    }

    public function test_more_than_one_query_batch_still_produces_one_complete_message(): void
    {
        $hosts = [];
        for ($id = 1; $id <= 1000; $id++) $hosts[] = $this->host($id);
        DB::enableQueryLog();
        $this->dispatch(second: $hosts);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThan(70, count($queries));
        $this->assertCount(1, DigestfixturePlugin::$sent);
        $this->assertSame(1000, substr_count(DigestfixturePlugin::$sent[0]['content'], '<tr><td>'));
        $this->assertStringContainsString('/servicedetail?id=1000"', DigestfixturePlugin::$sent[0]['content']);
    }

    public function test_template_upgrade_is_idempotent_and_preserves_existing_customization(): void
    {
        DB::table('email_templates')->where('name', ProductExpiryDigest::NAME)->update(['message' => 'Custom body', 'disabled' => 1]);
        $this->migration()->up();
        $this->assertSame(1, DB::table('email_templates')->where('name', ProductExpiryDigest::NAME)->count());
        $row = DB::table('email_templates')->where('name', ProductExpiryDigest::NAME)->first();
        $this->assertSame('Custom body', $row->message);
        $this->assertSame(1, $row->disabled);
    }
}
