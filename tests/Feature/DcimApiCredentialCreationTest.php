<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimApiCredentialCreationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['api', 'configuration']);
    }

    public function test_generated_api_passwords_use_bcrypt_and_match_the_supplier_credentials(): void
    {
        $driver = new class extends Dcim {
            public array $sent = [];

            public function post($action, $data = [], $timeout = 30)
            {
                $this->sent[] = $data;

                return ['status' => 'success'];
            }
        };
        $this->assertSame(200, $driver->createApi('192.0.2.10')['status']);
        $api = DB::table('api')->sole();
        $this->assertSame('bcrypt', password_get_info($api->password)['algoName']);
        $this->assertTrue(password_verify($driver->sent[0]['api_password'], $api->password));
        $this->assertSame($driver->sent[0]['api_username'], $api->username);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->postJson('/api/host_server', ['id' => 0], [
            'Authorization' => 'Basic '.base64_encode($api->username.':'.$driver->sent[0]['api_password']),
        ])->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
        $this->assertSame(400, $driver->createApi('192.0.2.10')['status']);
        $this->assertCount(1, $driver->sent);
        $this->assertSame(200, $driver->createApi('192.0.2.10', false)['status']);
        $updated = DB::table('api')->sole();
        $this->assertNotSame($api->password, $updated->password);
        $this->assertTrue(password_verify($driver->sent[1]['api_password'], $updated->password));
        $this->assertSame('bcrypt', password_get_info($updated->password)['algoName']);
    }

    public function test_supplier_failure_does_not_create_local_credentials(): void
    {
        $driver = new class extends Dcim {
            public function post($action, $data = [], $timeout = 30)
            {
                return ['status' => 'error'];
            }
        };
        $this->assertSame(400, $driver->createApi('192.0.2.10')['status']);
        $this->assertDatabaseCount('api', 0);
    }
}
