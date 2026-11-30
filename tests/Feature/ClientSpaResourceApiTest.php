<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientSpaResourceApiTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin',
            'api_resource_log', 'host', 'products', 'api_user_product']);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'spa-resource-api-fixture'],
            ['setting' => 'allow_resource_api', 'value' => '1'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'api_open' => 1, 'api_password' => 'must-not-leak'],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'api_open' => 1, 'api_password' => 'other-secret'],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'profile']);
        DB::table('products')->insert(['id' => 11, 'name' => 'Cloud']);
        DB::table('host')->insert([
            ['id' => 91, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Active'],
            ['id' => 92, 'uid' => 8, 'productid' => 11, 'domainstatus' => 'Active'],
        ]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
    }

    public function test_resource_api_overview_is_private_projected_and_aggregates_seven_days_once(): void
    {
        $yesterday = CarbonImmutable::today(config('app.timezone'))->subDay()->addHour()->getTimestamp();
        DB::table('api_resource_log')->insert([
            ['uid' => 7, 'pid' => 11, 'create_time' => $yesterday],
            ['uid' => 7, 'pid' => 11, 'create_time' => $yesterday + 1],
            ['uid' => 8, 'pid' => 11, 'create_time' => $yesterday + 1],
        ]);
        DB::enableQueryLog();
        $response = $this->getJson('/v1/client/security/resource-api?uid=8')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.client.agent_count', 1)
            ->assertJsonPath('data.client.host_count', 1)->assertJsonPath('data.client.api_count', 2)
            ->assertJsonPath('data.client.ratio', '0.00%')->assertJsonCount(7, 'data.form_api')
            ->assertJsonMissingPath('data.client.api_password');
        $this->assertStringNotContainsString('must-not-leak', $response->getContent());
        $this->assertStringNotContainsString('other-secret', $response->getContent());
        $aggregates = array_filter(DB::getQueryLog(), static fn ($query) => str_contains($query['query'], 'day_0'));
        $this->assertCount(1, $aggregates);
    }

    public function test_contact_cannot_read_open_or_reset_resource_api_even_with_profile_permission(): void
    {
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]));
        DB::enableQueryLog();
        $this->getJson('/v1/client/security/resource-api')->assertForbidden();
        $this->putJson('/v1/client/security/resource-api', ['api_open' => 0, 'contactid' => 0])->assertForbidden();
        $this->postJson('/v1/client/security/resource-api/reset', ['contactid' => 0])->assertForbidden();
        $writes = array_filter(DB::getQueryLog(), static fn ($query) => preg_match('/^(?:insert|update|delete)\b/i', $query['query']));
        $this->assertSame([], $writes);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_open' => 1, 'api_password' => 'must-not-leak']);
    }

    public function test_open_validates_scalar_switch_and_eligibility_before_write(): void
    {
        $this->putJson('/v1/client/security/resource-api', ['api_open' => [1]])->assertOk()->assertJsonPath('status', 400);
        DB::table('configuration')->insert(['setting' => 'allow_resource_api_phone', 'value' => 1]);
        DB::table('clients')->where('id', 7)->update(['api_open' => 0, 'phonenumber' => '']);
        $this->putJson('/v1/client/security/resource-api', ['api_open' => 1])->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_open' => 0]);
        DB::table('clients')->where('id', 7)->update(['phonenumber' => '13800138000']);
        $this->putJson('/v1/client/security/resource-api', ['api_open' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_open' => 1]);
    }

    public function test_reset_obeys_configured_secondary_verification(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'second_verify_home', 'value' => 1],
            ['setting' => 'second_verify_action_home', 'value' => 'modify_api_pwd'],
        ]);
        DB::table('clients')->where('id', 7)->update(['email' => 'owner@example.test', 'second_verify' => 1]);
        $this->postJson('/v1/client/security/resource-api/reset')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_password' => 'must-not-leak']);
        tp_cache('modify_api_pwd_owner@example.test', '123456');
        $this->postJson('/v1/client/security/resource-api/reset', ['code' => '123456'])->assertOk()->assertJsonPath('status', 200);
        $this->assertNotSame('must-not-leak', DB::table('clients')->where('id', 7)->value('api_password'));
    }
}
