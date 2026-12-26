<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientModulePanelTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'products', 'host', 'zjmf_finance_api']);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'module-panel-test']);
        DB::table('clients')->insert([['id' => 7, 'status' => 1], ['id' => 9, 'status' => 1]]);
        DB::table('products')->insert(['id' => 21, 'api_type' => 'zjmf_api', 'type' => 'dcimcloud', 'zjmf_api_id' => 1]);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Active', 'dcimid' => 81]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://provider.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-session', 60);
    }

    private function token(int $uid): string
    {
        $key = str_repeat('client-panel-test', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'contactid' => 0, 'username' => 'fixture'],
            'nbf' => time() - 1, 'ip' => '127.0.0.1'], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return $token;
    }

    public static function responses(): iterable
    {
        yield 'missing message' => [['status' => '200'], ['status' => 200, 'msg' => '']];
        yield 'rule list' => [['status' => 'success', 'list' => [['id' => 1]]], ['status' => 200, 'msg' => '', 'list' => [['id' => 1]]]];
        yield 'business failure' => [['status' => 400, 'msg' => '端口已被占用'], ['status' => 400, 'msg' => '端口已被占用']];
        $unknown = ['status' => 400, 'uncertain' => true, 'msg' => '操作结果未确认，请核对最新状态'];
        yield 'no response' => [null, $unknown];
        yield 'missing status' => [['msg' => 'invalid'], $unknown];
        yield 'invalid status' => [['status' => true], $unknown];
        yield 'timeout' => [['status' => 400, 'msg' => 'CURL ERROR:timeout'], $unknown];
        yield 'gateway' => [['status' => 400, 'http_code' => 502, 'content' => '<html>gateway</html>'], $unknown];
    }

    #[DataProvider('responses')]
    public function test_custom_action_is_forwarded_once_and_preserves_empty_external_port(mixed $response, array $expected): void
    {
        $payload = ['func' => 'addNatAcl', 'name' => 'test & fixture', 'ext_port' => '', 'int_port' => '22', 'select-protocol' => '3'];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) => str_ends_with($url, '/provision/custom/81')
                && $method === 'POST' && $data === $payload)->andReturn($response);
        $this->postJson('/provision/custom/11', $payload, ['Authorization' => 'Bearer '.$this->token(7)])
            ->assertOk()->assertExactJson($expected);
    }

    public function test_explicit_session_expiry_refreshes_once_and_keeps_the_rule_id(): void
    {
        $payload = ['func' => 'delNatAcl', 'id' => '9'];
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url, $data) => str_ends_with($url, '/provision/custom/81') && $data === $payload)
            ->andReturn(['status' => '405']);
        $http->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url) => str_ends_with($url, '/zjmf_api_login'))
            ->andReturn(['status' => 200, 'jwt' => 'new-session']);
        $http->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url, $data, $timeout, $method, $headers) => str_ends_with($url, '/provision/custom/81')
                && $data === $payload && $headers === ['Authorization: Bearer new-session'])
            ->andReturn(['status' => 200]);
        $this->postJson('/provision/custom/11', $payload, ['Authorization' => 'Bearer '.$this->token(7)])
            ->assertOk()->assertJsonPath('status', 200);
    }

    public function test_module_content_handles_invalid_and_valid_html(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->times(3)
            ->withArgs(static fn ($url, $data) => str_contains($url, '/provision/custom/content?jwt=')
                && $data['id'] == 81 && $data['key'] === 'nat_acl' && str_ends_with($data['api_url'], '/provision/custom/11'))
            ->andReturn(null, ['status' => 200, 'data' => ['html' => []]], ['status' => 200, 'data' => ['html' => '<div>panel</div>']]);
        $url = '/provision/custom/content?id=11&key=nat_acl&jwt='.$this->token(7);
        foreach (['', '', '<div>panel</div>'] as $html) {
            $this->get($url)->assertOk()->assertContent($html);
        }
    }

    public function test_foreign_and_inactive_hosts_cannot_forward_operations(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $payload = ['func' => 'delNatAcl', 'id' => '9', 'uid' => 7];
        $this->postJson('/provision/custom/11', $payload, ['Authorization' => 'Bearer '.$this->token(9)])
            ->assertOk()->assertJsonPath('status', 406);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Suspended']);
        $this->postJson('/provision/custom/11', $payload, ['Authorization' => 'Bearer '.$this->token(7)])
            ->assertOk()->assertJsonPath('status', 406);
    }
}
