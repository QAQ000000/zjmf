<?php

namespace Tests\Feature;

use App\Services\Clients\Home\MccertVerification;
use App\Support\ClientJwt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class MccertCertificationPluginTest extends TestCase
{
    use ProductEditDatabase;

    private string $videoRoot;

    private string $authorization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'clients', 'configuration', 'plugin', 'certifi_person', 'certifi_company', 'certifi_log', 'invoices', 'invoice_items',
        ]);
        Schema::create('options', static function (Blueprint $table): void { $table->id(); });
        (require database_path('migrations/2026_11_28_000010_link_certification_attempts_to_invoices.php'))->up();
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'defaultgateway' => 'fixture_gateway'],
            ['id' => 9, 'status' => 1, 'defaultgateway' => 'fixture_gateway'],
        ]);
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'mccert-fixture-cookie',
        ]);
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'Mccert', 'status' => 1,
            'config' => json_encode([
                'amount' => '0', 'free' => 0, 'ali_liveness_code' => 'fixture-live-code',
                'ali_face_code' => 'fixture-face-code', 'threshold' => '0.7',
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->videoRoot = sys_get_temp_dir().'/zjmf-mccert-private-'.bin2hex(random_bytes(8));
        mkdir($this->videoRoot, 0700, true);
        $this->app->instance(MccertVerification::class, new MccertVerification($this->videoRoot));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->videoRoot));
        $token = ClientJwt::encode([
            'userinfo' => ['id' => 7, 'username' => 'mccert-test-client'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$token, 7);
        $this->authorization = 'Bearer '.$token;
    }

    public function test_plugin_is_natively_loadable_and_author_is_xiaotian(): void
    {
        $class = 'certification\\mccert\\MccertPlugin';
        $this->assertTrue(class_exists($class));
        $plugin = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $this->assertSame('Mccert', $plugin->info['name']);
        $this->assertSame('XiaoTian', $plugin->info['author']);
    }

    public function test_video_upload_is_rejected_until_server_side_consent_is_recorded(): void
    {
        $session = str_repeat('a', 64);
        $this->createPendingAttempt($session);
        Http::fake();

        $this->post('/mccert/verify', [
            'certify_id' => $session, 'type' => 'personal',
            'video' => UploadedFile::fake()->create('capture.webm', 4, 'video/webm'),
        ], ['Authorization' => $this->authorization, 'Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 403);
        Http::assertNothingSent();
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4, 'certify_id' => $session]);
    }

    public function test_consent_is_owner_scoped_and_records_only_a_timestamp(): void
    {
        $session = str_repeat('b', 64);
        $this->createPendingAttempt($session);
        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => 'personal', 'consent' => '1',
        ], ['Authorization' => $this->authorization])->assertOk()->assertJsonPath('status', 200);
        $notes = (string) DB::table('certifi_log')->where('uid', 7)->value('notes');
        $this->assertMatchesRegularExpression('/Mccert consent accepted at [0-9]{10}/', $notes);
        $this->assertStringNotContainsString('Fixture Person', $notes);
        $this->assertStringNotContainsString('11010519491231002X', $notes);

        $otherToken = ClientJwt::encode([
            'userinfo' => ['id' => 9, 'username' => 'other-client'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$otherToken, 9);
        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => 'personal', 'consent' => '1',
        ], ['Authorization' => 'Bearer '.$otherToken])->assertOk()->assertJsonPath('status', 404);
    }

    public function test_successful_face_verification_uses_provider_calls_and_cleans_private_video(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $session = str_repeat('c', 64);
        $this->createPendingAttempt($session);
        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => 'personal', 'consent' => '1',
        ], ['Authorization' => $this->authorization])->assertOk()->assertJsonPath('status', 200);
        Http::fake([
            'https://xeliveness.market.alicloudapi.com/identity/liveness_video_verification' => Http::response([
                'status' => 'OK', 'result' => [
                    'passed' => true, 'motions' => [['passed' => true, 'score' => 0.9]], 'feature_image_id' => 'fixture-face-1',
                ],
            ]),
            'https://xeliveness.market.alicloudapi.com/liveness/liveness_image/*' => Http::response(
                str_repeat('J', 1200), 200, ['Content-Type' => 'image/jpeg'],
            ),
            'https://zfa.market.alicloudapi.com/efficient/idfaceIdentity' => Http::response([
                'error_code' => 0, 'result' => ['Validate_Result' => 1, 'Similarity' => 0.98],
            ]),
        ]);

        $this->post('/mccert/verify', [
            'certify_id' => $session, 'type' => 'personal',
            'video' => UploadedFile::fake()->create('capture.webm', 4, 'video/webm'),
        ], ['Authorization' => $this->authorization, 'Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonMissing(['name' => 'Fixture Person']);

        Http::assertSent(static fn ($request) => str_ends_with($request->url(), '/identity/liveness_video_verification')
            && str_starts_with((string) ($request->data()['liveness_video_url'] ?? ''), 'https://mccert.example.test/api/mccert/video/'));
        Http::assertSent(static fn ($request) => str_ends_with($request->url(), '/efficient/idfaceIdentity')
            && ($request->data()['name'] ?? null) === 'Fixture Person'
            && ($request->data()['number'] ?? null) === '11010519491231002X'
            && ($request->data()['Threshold'] ?? null) === '0.7');
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 1, 'certify_id' => $session]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 1, 'certifi_type' => 'Mccert']);
        $this->assertSame([], glob($this->videoRoot.'/*') ?: []);
        $this->assertFileDoesNotExist(public_path('plugins/certification/mccert/api.php'));
        $this->assertFileDoesNotExist(public_path('plugins/certification/mccert/face.php'));
    }

    public function test_rejected_face_match_marks_the_native_attempt_failed_without_saving_the_video(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $session = str_repeat('e', 64);
        $this->createPendingAttempt($session);
        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => 'personal', 'consent' => '1',
        ], ['Authorization' => $this->authorization])->assertOk();
        Http::fake([
            'https://xeliveness.market.alicloudapi.com/identity/liveness_video_verification' => Http::response([
                'status' => 'OK', 'result' => [
                    'passed' => true, 'motions' => [['passed' => true, 'score' => 0.9]], 'feature_image_id' => 'fixture-face-2',
                ],
            ]),
            'https://xeliveness.market.alicloudapi.com/liveness/liveness_image/*' => Http::response(
                str_repeat('J', 1200), 200, ['Content-Type' => 'image/jpeg'],
            ),
            'https://zfa.market.alicloudapi.com/efficient/idfaceIdentity' => Http::response([
                'error_code' => 0, 'result' => ['Validate_Result' => 3],
            ]),
        ]);

        $this->post('/mccert/verify', [
            'certify_id' => $session, 'type' => 'personal',
            'video' => UploadedFile::fake()->create('capture.webm', 4, 'video/webm'),
        ], ['Authorization' => $this->authorization, 'Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissing(['number' => '11010519491231002X']);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 2]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 2, 'error' => '人脸核验未通过']);
        $this->assertSame([], glob($this->videoRoot.'/*') ?: []);
    }

    public function test_private_video_asset_requires_an_unexpired_hmac_capability(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $token = str_repeat('d', 64);
        $expires = time() + 120;
        $path = $this->videoRoot.'/'.$token.'.webm';
        file_put_contents($path, 'private-fixture-video');
        chmod($path, 0600);
        $signature = hash_hmac('sha256', $token.'|webm|'.$expires, (string) config('app.key'));

        $this->get('/api/mccert/video/'.$token.'/webm/'.$expires.'/'.$signature)
            ->assertOk()->assertContent('private-fixture-video')
            ->assertHeader('Content-Type', 'video/webm')
            ->assertHeader('Cache-Control', 'private, no-store, max-age=0');
        $this->get('/api/mccert/video/'.$token.'/webm/'.(time() - 1).'/'.$signature)->assertNotFound();
        $this->get('/api/mccert/video/'.$token.'/webm/'.$expires.'/'.str_repeat('0', 64))->assertNotFound();
    }

    private function createPendingAttempt(string $session): void
    {
        DB::table('certifi_person')->insert([
            'auth_user_id' => 7, 'auth_card_type' => 1, 'auth_real_name' => 'Fixture Person',
            'auth_card_number' => '11010519491231002X', 'status' => 4, 'certify_id' => $session,
            'auth_fail' => '', 'create_time' => time(), 'update_time' => time(),
        ]);
        DB::table('certifi_log')->insert([
            'uid' => 7, 'certifi_name' => 'Fixture Person', 'card_type' => 1,
            'idcard' => '11010519491231002X', 'status' => 4, 'type' => 1, 'certifi_type' => 'Mccert',
            'create_time' => time(), 'invoice_id' => 0, 'notes' => 'Mccert session created:'.$session.' at '.time(),
        ]);
    }
}
