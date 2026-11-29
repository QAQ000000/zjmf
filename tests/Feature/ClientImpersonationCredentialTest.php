<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use app\admin\model\AdminUserModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ClientImpersonationCredentialTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'option', 'configuration', 'user', 'role_user', 'user_token', 'clients', 'activity_log', 'admin_log',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'fixture-impersonation-cookie']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture account', 'status' => 1, 'password' => '']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_admin_impersonation_token_cannot_set_a_customer_password(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Fixture admin', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $token = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/login_by_user/7')->assertOk()->assertJsonPath('status', 200)->json('jwt');

        $this->assertSame('impersonation', ClientJwt::decode($token)->userinfo->credential_type);
        $this->assertPasswordChangeRejected($token);
    }

    public function test_legacy_admin_token_cannot_set_a_customer_password(): void
    {
        Schema::create('admin_user', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('password');
            $table->integer('last_login_time')->default(0);
            $table->string('last_login_ip')->default('');
        });
        $credentials = ['username' => 'legacy-admin', 'password' => 'Fixture-admin-password'];
        DB::table('admin_user')->insert(array_replace($credentials, [
            'id' => 7, 'password' => cmf_password($credentials['password']),
        ]));

        $result = (new AdminUserModel())->adminVerify($credentials);
        $this->assertSame(200, $result['status']);
        $this->assertSame('admin', ClientJwt::decode($result['jwt'])->userinfo->credential_type);
        $this->assertPasswordChangeRejected($result['jwt']);
    }

    private function assertPasswordChangeRejected(string $token): void
    {
        $this->putJson('/openapi/password', ['new_password' => 'Fixture-replacement-password'], [
            'Authorization' => 'JWT '.$token,
        ])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame('', DB::table('clients')->where('id', 7)->value('password'));
        $this->assertFalse(Cache::has('client_user_update_pass_7'));
    }
}
