<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Provision;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use ZipArchive;

final class ClientSpaSslTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin',
            'host', 'products', 'orders', 'certssl_orderinfo', 'certssl_product', 'certssl_download', 'sms_country', 'zjmf_finance_api']);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'spa-ssl-fixture']);
        DB::table('clients')->insert([['id' => 7, 'username' => 'Owner', 'status' => 1], ['id' => 8, 'username' => 'Other', 'status' => 1]]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        DB::table('products')->insert(['id' => 11, 'name' => 'TLS Certificate', 'type' => 'ssl', 'api_type' => 'normal']);
        DB::table('orders')->insert(['id' => 21, 'uid' => 7, 'invoiceid' => 31]);
        DB::table('host')->insert(['id' => 91, 'uid' => 7, 'productid' => 11, 'orderid' => 21, 'domainstatus' => 'Issue_Active']);
        DB::table('host')->insert(['id' => 92, 'uid' => 8, 'productid' => 11, 'domainstatus' => 'Active']);
        DB::table('certssl_orderinfo')->insert(['id' => 51, 'hostid' => 91, 'cert_pid' => 17, 'server_name' => 'fixture',
            'used_domainNames' => 'example.test', 'domainNames' => "www.example.test\napi.example.test", 'csr_key' => 'PRIVATE KEY FIXTURE', 'lastname' => 'Owner']);
        DB::table('certssl_product')->insert(['id' => 17, 'p_id' => 17, 'server_name' => 'fixture', 'brand_name' => 'Fixture CA']);
        DB::table('certssl_download')->insert(['id' => 61, 'co_id' => 51, 'certContent' => 'CERTIFICATE FIXTURE', 'midCertContent' => 'ROOT FIXTURE']);
        DB::table('sms_country')->insert(['id' => 37, 'iso' => 'CN', 'name_zh' => '中国']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
    }

    public function test_ssl_read_is_owned_json_without_private_key_or_certificate_contents(): void
    {
        $this->getJson('/v1/client/hosts/91/ssl')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host.invoice_id', 31)->assertJsonPath('data.order.domainNames_arr.1', 'api.example.test')
            ->assertJsonPath('data.product.brand_name', 'Fixture CA')->assertJsonPath('data.downloadable', true)
            ->assertJsonPath('data.countries.0.iso', 'CN')->assertJsonMissingPath('data.order.csr_key')
            ->assertDontSee('PRIVATE KEY FIXTURE')->assertDontSee('CERTIFICATE FIXTURE');
        $this->getJson('/v1/client/hosts/92/ssl?uid=8')->assertNotFound();
    }

    public function test_products_contact_can_read_but_cannot_issue_or_download_and_foreign_ids_never_reach_sdk(): void
    {
        $this->app->instance(Provision::class, new ClientSpaSslProvisionFixture(function () {
            $this->fail('Forbidden or invalid calls must not reach the certificate SDK');
        }));
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]));
        $this->getJson('/v1/client/hosts/91/ssl')->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/v1/client/hosts/91/ssl/actions/issue', $this->issue())->assertOk()->assertJsonPath('status', 403);
        $this->getJson('/v1/client/hosts/91/ssl/download')->assertOk()->assertJsonPath('status', 403);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']))
            ->postJson('/v1/client/hosts/92/ssl/actions/issue', $this->issue())->assertNotFound();
        $this->postJson('/v1/client/hosts/91/ssl/actions/arbitraryMethod')->assertNotFound();
        $this->postJson('/v1/client/hosts/91/ssl/actions/issue', ['used_domainNames' => ['bad']])->assertOk()->assertJsonPath('status', 406);
    }

    public function test_local_provider_receives_only_validated_fields_and_server_owned_identity(): void
    {
        $calls = 0;
        $this->app->instance(Provision::class, new ClientSpaSslProvisionFixture(function ($action, $request, $hostid) use (&$calls) {
            $calls++;
            $input = $request->param();
            $this->assertSame('issue', $action);
            $this->assertSame(91, $hostid);
            $this->assertSame(7, $request->uid);
            $this->assertSame(91, $input['id']);
            $this->assertSame('issue', $input['func']);
            $this->assertSame('example.test', $input['used_domainNames']);
            $this->assertArrayNotHasKey('uid', $input);
            $this->assertArrayNotHasKey('unexpected', $input);

            return ['status' => 'success', 'data' => ['host' => ['domainstatus' => 'Verifiy_Active']]];
        }));
        $this->postJson('/v1/client/hosts/91/ssl/actions/issue', $this->issue() + ['uid' => 8, 'id' => 92, 'func' => 'arbitraryMethod', 'unexpected' => '<script>'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 91, 'uid' => 7, 'domainstatus' => 'Verifiy_Active']);
        $this->assertSame(1, $calls);
    }

    public function test_fixed_validation_actions_and_pending_services_preserve_business_errors(): void
    {
        $calls = 0;
        $this->app->instance(Provision::class, new ClientSpaSslProvisionFixture(function ($action, $request, $hostid) use (&$calls) {
            $calls++;
            $this->assertSame('getVerifiedInfo', $action);
            $this->assertSame(91, $hostid);

            return ['status' => 'success', 'data' => ['info' => ['dcvMethod' => 'dns', 'hostRecord' => '_validation'], 'list' => []]];
        }));
        $this->postJson('/v1/client/hosts/91/ssl/actions/getVerifiedInfo', ['domainName' => 'example.test'])->assertOk()
            ->assertJsonPath('data.info.hostRecord', '_validation');
        $this->postJson('/v1/client/hosts/91/ssl/actions/replaceDcvMethod', ['verifyMethod' => 'arbitrary'])->assertOk()->assertJsonPath('status', 406);
        DB::table('host')->where('id', 91)->update(['domainstatus' => 'Pending']);
        $this->postJson('/v1/client/hosts/91/ssl/actions/getVerifiedStatus')->assertOk()->assertJsonPath('status', 406);
        $this->getJson('/v1/client/hosts/91/ssl/download')->assertOk()->assertJsonPath('status', 406);
        $this->assertSame(1, $calls);
    }

    public function test_download_is_a_private_archive_from_owned_certificate_without_public_files(): void
    {
        $response = $this->get('/v1/client/hosts/91/ssl/download');
        $response->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            $this->assertSame(0600, fileperms($file) & 0777);
            $archive = new ZipArchive;
            $this->assertTrue($archive->open($file));
            $this->assertSame('CERTIFICATE FIXTURE', $archive->getFromName('cert.pem'));
            $this->assertSame('ROOT FIXTURE', $archive->getFromName('rootcert.pem'));
            $this->assertSame('PRIVATE KEY FIXTURE', $archive->getFromName('privatekey.key'));
            $archive->close();
        } finally {
            unlink($file);
        }
        $this->get('/v1/client/hosts/92/ssl/download')->assertNotFound();
    }

    public function test_upstream_uses_immutable_host_binding_and_rechecks_ownership_after_provider(): void
    {
        DB::table('host')->where('id', 91)->update(HostUpstreamBinding::snapshot([
            'api_type' => 'zjmf_api', 'type' => 'ssl', 'zjmf_api_id' => 5,
        ]) + ['dcimid' => 501]);
        DB::table('products')->where('id', 11)->update(['api_type' => 'normal', 'type' => 'hostingaccount', 'zjmf_api_id' => 99]);
        DB::table('zjmf_finance_api')->insert(['id' => 5, 'hostname' => 'https://ssl-provider.example.invalid',
            'username' => 'fixture', 'password' => aesPasswordEncode('fixture')]);
        Cache::put('zjmf_finance_jwt_5', 'fixture-provider-token', 600);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(function ($url, $body) {
                return str_contains($url, 'ssl-provider.example.invalid') && $body['id'] === 501 && $body['func'] === 'getAllInfo';
            })
            ->andReturnUsing(function () {
                DB::table('host')->where('id', 91)->update(['uid' => 8]);

                return ['status' => 200, 'data' => ['orderInfo' => ['used_domainNames' => 'sensitive.example.test']]];
            });
        $this->getJson('/v1/client/hosts/91/ssl')->assertNotFound()->assertDontSee('sensitive.example.test');
    }

    private function issue(): array
    {
        return ['used_domainNames' => 'example.test', 'email' => 'owner@example.test', 'lastname' => 'Owner',
            'firstname' => 'Fixture', 'telephone' => '13800000000', 'is_csr' => 0];
    }
}

final class ClientSpaSslProvisionFixture extends Provision
{
    public function __construct(private \Closure $handler) {}

    public function sslCertCustomButton($name, $req, $hostid = 0, $type = 'client')
    {
        return ($this->handler)($name, $req, $hostid, $type);
    }
}
