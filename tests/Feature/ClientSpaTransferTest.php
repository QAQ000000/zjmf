<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientSpaTransferTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin',
            'transfer', 'host', 'products', 'activity_log']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'spa-transfer-fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Sender', 'email' => 'sender@example.test', 'status' => 1],
            ['id' => 8, 'username' => 'Receiver', 'email' => 'receiver@example.test', 'status' => 1],
            ['id' => 9, 'username' => 'Other', 'email' => 'other@example.test', 'status' => 1],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        DB::table('products')->insert(['id' => 11, 'name' => 'Cloud', 'pay_method' => 'prepayment']);
        DB::table('host')->insert([
            ['id' => 91, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'billingcycle' => 'monthly'],
            ['id' => 92, 'uid' => 8, 'productid' => 11, 'domainstatus' => 'Active', 'billingcycle' => 'monthly'],
        ]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Sender']));
    }

    public function test_transfer_lists_and_options_use_only_the_current_participant(): void
    {
        DB::table('transfer')->insert([
            ['id' => 1, 'uid' => 7, 'transfer_uid' => 8, 'host_id' => 91, 'status' => 0],
            ['id' => 2, 'uid' => 8, 'transfer_uid' => 7, 'host_id' => 92, 'status' => 0],
            ['id' => 3, 'uid' => 8, 'transfer_uid' => 9, 'host_id' => 92, 'status' => 0],
        ]);
        $this->getJson('/v1/client/transfers?uid=8')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 2)->assertJsonMissing(['id' => 3]);
        $this->getJson('/v1/client/transfers?direction=outgoing')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.list.0.direction', 'outgoing');
        $this->getJson('/v1/client/transfers?direction=incoming')->assertOk()->assertJsonPath('data.list.0.id', 2);
        $this->getJson('/v1/client/transfers/options')->assertOk()->assertJsonPath('data.hosts', []);
        $this->getJson('/v1/client/transfers?direction[]=incoming')->assertOk()->assertJsonPath('status', 406);
    }

    public function test_contact_without_manageproducts_is_rejected_before_any_write(): void
    {
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]));
        DB::enableQueryLog();
        $this->postJson('/v1/client/transfers', ['host_id' => 91, 'transfer_uid' => 8, 'remarks' => 'Test'])->assertOk()->assertJsonPath('status', 403);
        $this->getJson('/v1/client/transfers')->assertOk()->assertJsonPath('status', 403);
        $this->assertSame([], $this->writes());
    }

    public function test_foreign_host_and_self_transfer_are_rejected_without_mutation(): void
    {
        DB::enableQueryLog();
        $this->postJson('/v1/client/transfers', ['uid' => 8, 'host_id' => 92, 'transfer_uid' => 9, 'remarks' => 'Not mine'])
            ->assertOk()->assertJsonPath('status', 406);
        $this->postJson('/v1/client/transfers', ['host_id' => 91, 'transfer_uid' => 7, 'remarks' => 'Self'])
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame([], $this->writes());
    }

    public function test_lookup_create_accept_and_repeat_follow_the_mature_core_transfer_contract(): void
    {
        $this->postJson('/v1/client/transfers/recipient', ['account' => 'receiver@example.test'])->assertOk()
            ->assertJsonPath('data.id', 8)->assertJsonMissingPath('data.email');
        $created = $this->postJson('/v1/client/transfers', ['host_id' => 91, 'transfer_uid' => 8, 'remarks' => 'Move to team account'])
            ->assertOk()->assertJsonPath('status', 200)->json('data.id');
        $this->postJson('/v1/client/transfers', ['host_id' => 91, 'transfer_uid' => 8, 'remarks' => 'Duplicate'])
            ->assertOk()->assertJsonPath('status', 406);
        $this->postJson('/v1/client/transfers/'.$created.'/accept', ['uid' => 8])->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseHas('host', ['id' => 91, 'uid' => 7]);
        $this->withToken(createJwt(['id' => 8, 'username' => 'Receiver']))->postJson('/v1/client/transfers/'.$created.'/accept')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 91, 'uid' => 8]);
        $this->assertDatabaseHas('transfer', ['id' => $created, 'status' => 1]);
        $this->postJson('/v1/client/transfers/'.$created.'/accept')->assertOk()->assertJsonPath('status', 406);
    }

    public function test_completed_sender_history_does_not_expose_the_new_owners_changed_host_details(): void
    {
        DB::table('transfer')->insert(['id' => 1, 'uid' => 7, 'transfer_uid' => 8, 'host_id' => 91, 'status' => 1]);
        DB::table('host')->where('id', 91)->update(['uid' => 8, 'domain' => 'private-new-domain', 'dedicatedip' => '10.20.30.40']);
        $this->getJson('/v1/client/transfers')->assertOk()->assertJsonPath('data.list.0.domain', '')
            ->assertJsonPath('data.list.0.dedicatedip', '')->assertJsonMissing(['domain' => 'private-new-domain']);
    }

    public function test_stale_host_ownership_cannot_be_claimed_by_an_old_pending_transfer(): void
    {
        DB::table('transfer')->insert(['id' => 1, 'uid' => 7, 'transfer_uid' => 8, 'host_id' => 91, 'status' => 0]);
        DB::table('host')->where('id', 91)->update(['uid' => 9]);
        $this->withToken(createJwt(['id' => 8, 'username' => 'Receiver']));
        DB::enableQueryLog();
        $this->postJson('/v1/client/transfers/1/accept')->assertOk()->assertJsonPath('status', 406);
        $this->assertSame([], $this->writes());
        $this->assertDatabaseHas('host', ['id' => 91, 'uid' => 9]);
        $this->assertDatabaseHas('transfer', ['id' => 1, 'status' => 0]);
    }

    public function test_refuse_and_cancel_are_limited_to_the_correct_pending_participant(): void
    {
        DB::table('transfer')->insert(['id' => 1, 'uid' => 7, 'transfer_uid' => 8, 'host_id' => 91, 'status' => 0]);
        $this->withToken(createJwt(['id' => 9, 'username' => 'Other']))->postJson('/v1/client/transfers/1/cancel')
            ->assertOk()->assertJsonPath('status', 406);
        $this->withToken(createJwt(['id' => 8, 'username' => 'Receiver']))->postJson('/v1/client/transfers/1/refuse')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('transfer', ['id' => 1, 'status' => 2]);
        DB::table('transfer')->where('id', 1)->update(['status' => 0]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Sender']))->postJson('/v1/client/transfers/1/cancel')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseMissing('transfer', ['id' => 1]);
        $this->assertDatabaseHas('host', ['id' => 91, 'uid' => 7]);
    }

    private function writes(): array
    {
        return array_values(array_filter(DB::getQueryLog(), static fn ($query) => preg_match('/^(?:insert|update|delete)\b/i', $query['query'])));
    }
}
