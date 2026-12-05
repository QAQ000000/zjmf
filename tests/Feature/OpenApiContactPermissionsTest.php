<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiContactPermissionsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'affiliates', 'affiliates_withdraw', 'clients', 'configuration', 'contacts',
            'credit', 'currencies', 'customfields', 'host', 'invoice_items', 'invoices', 'plugin', 'products',
            'ticket', 'ticket_department', 'ticket_reply', 'ticket_status',
        ]);
        Schema::table('affiliates', static fn ($table) => $table->decimal('withdraw_ing', 12, 2)->default(0));
        DB::table('configuration')->insert([
            ['setting' => 'affiliate_enabled', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi_contact_fixture'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'credit' => 20, 'currency' => 1],
            ['id' => 8, 'status' => 1, 'credit' => 20, 'currency' => 1],
        ]);
        DB::table('contacts')->insert([
            ['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products, orders'],
            ['id' => 42, 'uid' => 7, 'status' => 1, 'permissions' => 'tickets, invoices, affiliates'],
            ['id' => 43, 'uid' => 7, 'status' => 0, 'permissions' => 'tickets,invoices,affiliates'],
            ['id' => 44, 'uid' => 8, 'status' => 1, 'permissions' => 'tickets,invoices,affiliates'],
            ['id' => 45, 'uid' => 7, 'status' => 1, 'permissions' => 'invoices_extra,tickets_extra,affiliates_extra'],
        ]);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('affiliates')->insert(['uid' => 7, 'balance' => 25]);
    }

    public static function deniedRoutes(): iterable
    {
        yield 'ticket list' => ['GET', '/tickets?page=1&limit=20'];
        yield 'ticket creation page' => ['GET', '/tickets/page'];
        yield 'ticket detail mark as read' => ['GET', '/tickets/51'];
        yield 'ticket create' => ['POST', '/tickets', ['department_id' => 1, 'title' => 'Fixture', 'content' => 'Fixture']];
        yield 'ticket reply' => ['POST', '/tickets/51/reply', ['content' => 'Fixture']];
        yield 'invoice detail' => ['GET', '/invoices/71'];
        yield 'merge invoices' => ['POST', '/invoices/combines', ['ids' => [71, 72]]];
        yield 'recharge page' => ['GET', '/funds'];
        yield 'recharge' => ['POST', '/funds', ['amount' => 10, 'payment' => 'fixture']];
        yield 'account ledger' => ['GET', '/transactions/funds'];
        yield 'payment page' => ['POST', '/pay', ['invoiceid' => 71, 'flag' => 1, 'payment' => 'fixture']];
        yield 'use balance' => ['POST', '/invoices/71/fund'];
        yield 'remove balance' => ['DELETE', '/invoices/71/fund'];
        yield 'credit payment' => ['POST', '/invoices/71/credit'];
        yield 'payment status' => ['GET', '/invoices/71/status'];
        yield 'affiliate withdrawal' => ['POST', '/affiliates/withdraw', ['num' => 5]];
    }

    #[DataProvider('deniedRoutes')]
    public function test_contact_without_permission_is_rejected_without_business_writes(string $method, string $route, array $input = []): void
    {
        $jwt = $this->token(41);
        DB::enableQueryLog();
        $this->withToken($jwt)->json($method, '/openapi'.$route, $input)->assertOk()->assertJsonPath('status', 403);
        $writes = array_filter(DB::getQueryLog(), static fn (array $query): bool => preg_match('/^\s*(?:insert|update|delete)\b/i', $query['query']) === 1);
        $this->assertSame([], $writes);
    }

    public function test_exact_permission_applies_to_active_contacts_of_the_current_main_account(): void
    {
        foreach ([43, 44, 45, 100] as $contact) {
            $this->withToken($this->token($contact))->getJson('/openapi/invoices/71/status?contactid=42&uid=8')
                ->assertOk()->assertJsonPath('status', 403);
        }
        foreach ([0, 42] as $contact) {
            $this->withToken($this->token($contact))->getJson('/openapi/invoices/71/status')
                ->assertOk()->assertJsonPath('status', 1000);
            $this->getJson('/openapi/tickets/page')->assertOk()->assertJsonPath('status', 200);
        }
    }

    public function test_affiliate_permission_allows_withdrawal_for_the_linked_account(): void
    {
        $response = $this->withToken($this->token(42))->postJson('/openapi/affiliates/withdraw', ['num' => 5])->assertOk();
        $this->assertSame(200, $response->json('status'), (string) $response->json('msg'));
        $this->assertDatabaseHas('affiliates', ['uid' => 7, 'balance' => 20]);
        $this->assertDatabaseHas('affiliates_withdraw', ['uid' => 7, 'num' => 5, 'status' => 1]);
    }

    private function token(int $contactId): string
    {
        return createJwt(['id' => 7, 'username' => 'contact-fixture', 'contactid' => $contactId]);
    }
}
