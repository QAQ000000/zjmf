<?php

namespace Tests\Feature;

use App\Services\Client\TicketWriteInput;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClientSpaTicketTest extends TestCase
{
    use ProductEditDatabase;

    public static array $effects = [];

    private string $files;

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/client_spa_ticket_effects.php';
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin', 'ticket', 'ticket_reply',
            'ticket_department', 'ticket_status', 'host', 'products', 'orders', 'customfields', 'customfieldsvalues', 'user',
            'ticket_department_admin', 'ticket_deliver', 'ticket_deliver_products', 'ticket_deliver_department', 'ticket_department_upstream']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'client_spa_ticket_fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'username' => 'Mine', 'email' => 'mine@example.invalid'],
            ['id' => 8, 'status' => 1, 'username' => 'Other', 'email' => 'other@example.invalid'],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        DB::table('ticket_department')->insert(['id' => 2, 'name' => 'Support', 'hidden' => 0]);
        DB::table('ticket_status')->insert(['id' => 3, 'title' => 'Customer replied', 'color' => '#123456']);
        DB::table('products')->insert(['id' => 1, 'name' => 'Product', 'api_type' => 'normal', 'server_group' => 0]);
        DB::table('host')->insert([
            ['id' => 91, 'uid' => 7, 'productid' => 1, 'domainstatus' => 'Active'],
            ['id' => 92, 'uid' => 8, 'productid' => 1, 'domainstatus' => 'Active'],
        ]);
        DB::table('ticket')->insert([
            ['id' => 21, 'tid' => '888888', 'uid' => 7, 'dptid' => 2, 'title' => 'Mine', 'content' => 'Initial', 'host_id' => 91, 'client_unread' => 1],
            ['id' => 22, 'tid' => '888889', 'uid' => 8, 'dptid' => 2, 'title' => 'Other', 'content' => 'Foreign', 'host_id' => 92, 'client_unread' => 1],
        ]);
        DB::table('ticket_reply')->insert(['id' => 31, 'tid' => 21, 'uid' => 7, 'content' => 'Internal id reply', 'create_time' => 2]);
        $this->files = sys_get_temp_dir().'/zjmf-spa-ticket-'.bin2hex(random_bytes(6));
        mkdir($this->files, 0700, true);
        config(['ticket_attachments' => $this->files.'/']);
        self::$effects = [];
        $this->withToken(createJwt(['id' => 7, 'username' => 'Mine']));
    }

    protected function tearDown(): void
    {
        if (isset($this->files)) {
            (new Filesystem)->deleteDirectory($this->files);
        }
        parent::tearDown();
    }

    public function test_ticket_internal_ids_and_replies_are_projected_consistently(): void
    {
        $this->getJson('/v1/client/tickets')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.list.0.id', 21)->assertJsonPath('data.list.0.tid', '888888');
        $this->getJson('/v1/client/tickets/21')->assertOk()->assertJsonPath('data.ticket.id', 21)
            ->assertJsonPath('data.replies.0.content', 'Internal id reply')->assertJsonMissingPath('data.ticket.token')
            ->assertJsonMissingPath('data.ticket.c');
        $this->assertDatabaseHas('ticket', ['id' => 21, 'client_unread' => 0]);
        $this->assertDatabaseHas('ticket', ['id' => 22, 'client_unread' => 1]);
        $this->getJson('/v1/client/tickets/22?uid=8')->assertNotFound();
    }

    public function test_create_uses_host_id_and_validates_foreign_hosts_before_any_write(): void
    {
        $input = ['department_id' => 2, 'host_id' => 92, 'priority' => 'medium', 'title' => 'Create', 'content' => 'Text'];
        DB::enableQueryLog();
        $this->postJson('/v1/client/tickets', $input + ['uid' => 8, 'hostid' => 91, 'is_api' => 1])->assertOk()->assertJsonPath('status', 406);
        $this->assertSame([], self::$effects);
        $this->assertCount(0, array_filter(DB::getQueryLog(), static fn ($q) => preg_match('/^(insert|update|delete)\b/i', $q['query'])));
        $result = $this->postJson('/v1/client/tickets', array_replace($input, ['host_id' => 91, 'uid' => 8, 'is_api' => 1]))->assertOk();
        $this->assertSame(200, $result->json('status'), $result->getContent());
        $this->assertDatabaseHas('ticket', ['id' => $result->json('data.id'), 'host_id' => 91, 'uid' => 7, 'is_receive' => 0]);
        $this->assertContains('deliver', array_column(self::$effects, 0));
        $this->assertContains('ticket_open', array_column(self::$effects, 0));
    }

    public function test_required_custom_fields_and_contact_permission_are_enforced(): void
    {
        DB::table('customfields')->insert(['id' => 61, 'type' => 'ticket', 'relid' => 2, 'required' => 1,
            'fieldname' => 'Region', 'fieldtype' => 'dropdown', 'fieldoptions' => 'East,West']);
        $input = ['department_id' => 2, 'title' => 'Create', 'content' => 'Text'];
        $this->postJson('/v1/client/tickets', $input)->assertOk()->assertJsonPath('status', 406);
        $this->postJson('/v1/client/tickets', $input + ['custom_fields' => [61 => 'Wrong']])->assertOk()->assertJsonPath('status', 406);
        $response = $this->postJson('/v1/client/tickets', $input + ['custom_fields' => [61 => 'East']])->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 61, 'relid' => $response->json('data.id'), 'value' => 'East']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]))
            ->postJson('/v1/client/tickets', $input)->assertOk()->assertJsonPath('status', 403);
    }

    public function test_reply_ownership_and_attachment_receipts_reject_cross_customer_inputs(): void
    {
        $this->postJson('/v1/client/tickets/22/reply', ['content' => 'Forbidden', 'uid' => 8])->assertNotFound();
        $input = app(TicketWriteInput::class);
        $input->receipt(8, 'other^attachment.txt');
        $this->postJson('/v1/client/tickets/21/reply', ['content' => 'Forbidden', 'attachment' => ['other^attachment.txt']])
            ->assertOk()->assertJsonPath('status', 406);
        $response = $this->postJson('/v1/client/tickets/21/reply', ['content' => 'Native reply', 'uid' => 8, 'is_api' => 1])->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());
        $this->assertDatabaseHas('ticket_reply', ['tid' => 21, 'uid' => 7, 'content' => 'Native reply', 'is_receive' => 0]);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_ticket_attachment_download_uses_bearer_and_checks_actual_ownership(): void
    {
        file_put_contents($this->files.'/one^fixture.txt', 'safe fixture');
        DB::table('ticket_reply')->where('id', 31)->update(['attachment' => 'one^fixture.txt']);
        $this->get('/v1/client/tickets/21/attachments/one%5Efixture.txt')->assertOk();
        $this->get('/v1/client/tickets/22/attachments/one%5Efixture.txt')->assertNotFound();
        $this->get('/v1/client/tickets/21/attachments/not-listed.txt')->assertNotFound();
    }
}
