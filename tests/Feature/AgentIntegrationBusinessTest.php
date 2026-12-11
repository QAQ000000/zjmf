<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\Business\AgentTools;
use App\Services\AgentIntegration\Business\ToolFailure;
use App\Services\AgentIntegration\IntegrationSchema;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AgentIntegrationBusinessTest extends TestCase
{
    use ProductEditDatabase;

    private const TOOLS = ['list_clients', 'list_invoices', 'list_hosts', 'list_tickets', 'add_ticket_note'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::connection()->setTablePrefix('shd_');
        }
        (new IntegrationSchema)->ensure();
        $this->createProductEditTables(['configuration', 'user', 'role', 'role_user', 'auth_rule', 'auth_access',
            'currencies', 'clients', 'invoices', 'host', 'ticket', 'ticket_department_admin', 'ticket_note', 'ticket_reply']);
        DB::table('user')->insert(['id' => 17, 'user_login' => 'seller', 'user_type' => 1, 'user_status' => 1,
            'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0]);
        DB::table('role')->insert(['id' => 4, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 17, 'role_id' => 4]);
        foreach (self::TOOLS as $index => $tool) {
            $definition = AgentTools::definitions()[$tool];
            $id = 500 + $index;
            DB::table('auth_rule')->insert(['id' => $id, 'name' => $definition['permission'], 'status' => 1,
                'app' => 'admin', 'type' => 'admin_url']);
            DB::table('auth_access')->insert(['rule_id' => $id, 'role_id' => 4]);
        }
        DB::table('ticket_department_admin')->insert(['admin_id' => 17, 'dptid' => 1]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'default' => 1], ['id' => 2, 'code' => 'USD', 'default' => 0],
        ]);
        foreach ([11 => [17, 1], 12 => [17, 2], 13 => [18, 1], 14 => [0, 1]] as $id => [$seller, $currency]) {
            DB::table('clients')->insert(['id' => $id, 'sale_id' => $seller, 'currency' => $currency,
                'email' => 'private@example.invalid', 'password' => 'private', 'status' => 1, 'create_time' => $id]);
        }
        foreach ([1 => 11, 2 => 12, 3 => 13, 4 => 14, 5 => 15] as $id => $clientId) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => $clientId, 'total' => '20.66',
                'status' => 'Paid', 'delete_time' => $id === 1 ? 1 : 0, 'notes' => 'private']);
            DB::table('host')->insert(['id' => $id, 'uid' => $clientId, 'domainstatus' => 'Active',
                'nextduedate' => $id === 1 ? 0 : $id * 10, 'username' => 'private', 'password' => 'private']);
        }
        foreach ([1 => [11, 1], 2 => [12, 2], 3 => [13, 1], 4 => [14, 1], 5 => [12, 1]] as $id => [$clientId, $department]) {
            DB::table('ticket')->insert(['id' => $id, 'uid' => $clientId, 'dptid' => $department,
                'merged_ticket_id' => $id === 5 ? 1 : 0, 'content' => 'private', 'attachment' => 'private']);
        }
    }

    public function test_summary_filters_and_counts_use_current_sales_and_department_access(): void
    {
        $first = $this->callTool('list_clients', ['per_page' => 1, 'created_from' => 11]);
        $this->assertSame(2, $first['total']);
        $this->assertSame([12], array_column($first['items'], 'id'));
        $this->assertSame([11], array_column($this->callTool('list_clients', ['page' => 2, 'per_page' => 1])['items'], 'id'));
        $this->assertSame(['id', 'status', 'group_id', 'created_at'], array_keys((array) $first['items'][0]));

        $invoices = $this->callTool('list_invoices', ['status' => 'Paid']);
        $this->assertSame([2], array_column($invoices['items'], 'id'));
        $this->assertSame('20.66', $invoices['items'][0]->total);
        $this->assertSame('USD', $invoices['items'][0]->currency);
        $this->assertSame([2], array_column($this->callTool('list_hosts', ['due_to' => 100])['items'], 'id'));
        $tickets = $this->callTool('list_tickets');
        $this->assertSame([1], array_column($tickets['items'], 'id'));
        $this->assertSame(0, $this->callTool('list_tickets', ['department_id' => 2])['total']);
        $this->assertArrayNotHasKey('content', (array) $tickets['items'][0]);
        $this->assertArrayNotHasKey('attachment', (array) $tickets['items'][0]);

        DB::table('user')->where('id', 17)->update(['cat_ownerless' => 1]);
        $this->assertSame([14, 12, 11], array_column($this->callTool('list_clients')['items'], 'id'));
        DB::table('ticket_department_admin')->where('admin_id', 17)->where('dptid', 1)->delete();
        $this->assertSame([], $this->callTool('list_tickets')['items']);
        DB::table('role')->where('id', 4)->update(['status' => 0]);
        $this->assertFalse(app(AgentTools::class)->allowed($this->credential(), 'list_clients'));
    }

    public function test_notes_are_internal_plain_text_and_retries_recheck_scope(): void
    {
        $content = "<strong>Literal</strong> & support\nNext line";
        $input = ['ticket_id' => 1, 'content' => $content, 'idempotency_key' => 'case-1'];
        $first = $this->callTool('add_ticket_note', $input);
        $this->assertFalse($first['replayed']);
        $this->assertSame(array_replace($first, ['replayed' => true]), $this->callTool('add_ticket_note', $input));
        $this->assertDatabaseHas('ticket_note', ['id' => $first['note_id'], 'tid' => 1, 'admin' => 'seller',
            'content' => "<p>&lt;strong&gt;Literal&lt;/strong&gt; &amp; support<br>\nNext line</p>", 'attachment' => '']);
        $this->assertDatabaseCount('ticket_note', 1);
        $this->assertDatabaseCount('ticket_reply', 0);
        $this->assertDatabaseCount('agent_operations', 1);
        $this->assertSame(['success', 'replayed'], DB::table('agent_audit')->orderBy('id')->pluck('outcome')->all());
        $this->assertFailure('idempotency_conflict', array_replace($input, ['content' => 'changed']));
        foreach ([2, 3, 5, 99] as $ticketId) {
            $this->assertFailure('not_found', array_replace($input, ['ticket_id' => $ticketId]));
        }
        DB::table('ticket_department_admin')->where('admin_id', 17)->delete();
        $this->assertFailure('not_found', $input);
        $this->assertDatabaseCount('ticket_note', 1);
    }

    public function test_note_and_idempotency_record_roll_back_when_audit_cannot_be_written(): void
    {
        $this->rejectDatabaseWrite('fail_agent_audit', 'INSERT', DB::connection()->getTablePrefix().'agent_audit', 'blocked');
        try {
            $this->callTool('add_ticket_note', ['ticket_id' => 1, 'content' => 'rollback', 'idempotency_key' => 'case-2']);
            $this->fail('Expected the audit insert to fail.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('blocked', $exception->getMessage());
        }

        $this->assertDatabaseCount('ticket_note', 0);
        $this->assertDatabaseCount('agent_operations', 0);
        $this->assertDatabaseCount('agent_audit', 0);
    }

    public function test_tool_rejects_unexpected_arguments(): void
    {
        $this->expectException(ValidationException::class);
        $this->callTool('list_clients', ['sort_by' => 'password']);
    }

    private function assertFailure(string $code, array $input): void
    {
        try {
            $this->callTool('add_ticket_note', $input);
            $this->fail('Expected the note to be rejected.');
        } catch (ToolFailure $failure) {
            $this->assertSame($code, $failure->errorCode);
        }
    }

    private function credential(): object
    {
        return (object) ['id' => 1, 'admin_id' => 17, 'tools' => self::TOOLS];
    }

    private function callTool(string $tool, array $arguments = []): array
    {
        return app(AgentTools::class)->execute($this->credential(), $tool, $arguments, '192.0.2.10', 'business-test');
    }
}
