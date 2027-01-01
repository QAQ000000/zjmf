<?php

namespace Tests\Feature;

use App\Services\Clients\Home\MccertFaceProvider;
use App\Services\Clients\Home\MccertVerification;
use App\Support\ClientJwt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class MccertCertificationPluginTest extends TestCase
{
    use ProductEditDatabase;

    private const LIVENESS_URL = 'https://xeliveness.market.alicloudapi.com/identity/liveness_video_verification';

    private const LIVENESS_IMAGE_URL = 'https://xeliveness.market.alicloudapi.com/liveness/liveness_image/*';

    private const FACE_URL = 'https://zfa.market.alicloudapi.com/efficient/idfaceIdentity';

    private string $videoRoot;

    private string $authorization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'clients', 'configuration', 'plugin', 'certifi_person', 'certifi_company', 'certifi_log', 'invoices', 'invoice_items', 'host',
        ]);
        Schema::create('options', static function (Blueprint $table): void { $table->id(); });
        (require database_path('migrations/2026_11_28_000010_link_certification_attempts_to_invoices.php'))->up();
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'defaultgateway' => 'fixture_gateway', 'username' => 'mccert-test-client'],
            ['id' => 9, 'status' => 1, 'defaultgateway' => 'fixture_gateway', 'username' => 'other-client'],
        ]);
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'mccert-fixture-cookie',
        ]);
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'Mccert', 'status' => 1,
            'config' => json_encode([
                'amount' => '0', 'free' => 0, 'ali_liveness_code' => 'fixture-live-code',
                'ali_face_code' => 'fixture-face-code', 'similarity_min' => '800',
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

    /** The id is persisted in certify_id varchar(32), so it has to fit that column. */
    public function test_the_session_id_fits_the_native_certify_id_column(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $session = app(MccertVerification::class)->startSession(7, 1, []);

        $this->assertSame(200, $session['status']);
        $this->assertMatchesRegularExpression(MccertVerification::SESSION_ID_PATTERN, $session['certify_id']);
        $this->assertLessThanOrEqual(32, strlen($session['certify_id']));
    }

    public function test_video_upload_is_rejected_until_server_side_consent_is_recorded(): void
    {
        $session = self::sessionId('a');
        $this->createPendingAttempt($session);
        Http::fake();

        $this->post('/mccert/verify', [
            'certify_id' => $session, 'type' => 'personal', 'video' => $this->capture(),
        ], ['Authorization' => $this->authorization, 'Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 403);
        Http::assertNothingSent();
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4, 'certify_id' => $session]);
    }

    public function test_consent_is_owner_scoped_and_records_only_a_timestamp(): void
    {
        $session = self::sessionId('b');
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

    public function test_consent_is_refused_while_the_certification_invoice_is_unpaid(): void
    {
        $session = self::sessionId('c');
        $this->createPendingAttempt($session, invoiceId: 41);
        $this->insertInvoice(41, 'certifi_person', 'Unpaid');

        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => 'personal', 'consent' => '1',
        ], ['Authorization' => $this->authorization])->assertOk()->assertJsonPath('status', 409);

        DB::table('invoices')->where('id', 41)->update(['status' => 'Paid']);
        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => 'personal', 'consent' => '1',
        ], ['Authorization' => $this->authorization])->assertOk()->assertJsonPath('status', 200);
    }

    public function test_successful_face_verification_uses_provider_calls_and_cleans_private_video(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $session = self::sessionId('d');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        Http::fake([
            self::LIVENESS_URL => Http::response([
                'status' => 'OK', 'result' => [
                    'passed' => true, 'motions' => [['passed' => true, 'score' => 0.9]], 'feature_image_id' => 'fixture-face-1',
                ],
            ]),
            self::LIVENESS_IMAGE_URL => Http::response(str_repeat('J', 1200), 200, ['Content-Type' => 'image/jpeg']),
            self::FACE_URL => Http::response([
                'error_code' => 0, 'result' => ['Validate_Result' => 1, 'Similarity' => 861],
            ]),
        ]);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 200)->assertJsonMissing(['name' => 'Fixture Person']);

        Http::assertSent(static fn ($request) => str_ends_with($request->url(), '/identity/liveness_video_verification')
            && str_starts_with((string) ($request->data()['liveness_video_url'] ?? ''), 'https://mccert.example.test/api/mccert/video/'));
        Http::assertSent(static fn ($request) => str_ends_with($request->url(), '/efficient/idfaceIdentity')
            && ($request->data()['name'] ?? null) === 'Fixture Person'
            && ($request->data()['number'] ?? null) === '11010519491231002X'
            // Threshold is the provider's liveness threshold, so it is never sent as a face-similarity value.
            && !array_key_exists('Threshold', $request->data()));
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 1, 'certify_id' => $session, 'auth_fail' => '']);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 1, 'certifi_type' => 'Mccert', 'error' => '']);
        // The client name is only replaced when the administrator enabled that behaviour.
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'mccert-test-client']);
        $this->assertSame([], glob($this->videoRoot.'/*') ?: []);
        $this->assertFileDoesNotExist(public_path('plugins/certification/mccert/api.php'));
        $this->assertFileDoesNotExist(public_path('plugins/certification/mccert/face.php'));
    }

    public function test_a_passing_personal_attempt_renames_the_client_when_the_setting_is_enabled(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        DB::table('configuration')->insert(['setting' => 'certifi_realname', 'value' => '1']);
        $session = self::sessionId('e');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        $this->fakeProviders(1, 900);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Fixture Person']);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 1]);
    }

    public function test_a_passing_company_attempt_waits_for_manual_review_instead_of_certifying(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        DB::table('configuration')->insert(['setting' => 'certifi_realname', 'value' => '1']);
        $session = self::sessionId('f');
        $this->createPendingAttempt($session, type: 2);
        $this->acceptConsent($session, 'company');
        $this->fakeProviders(1, 900);

        $this->verify($session, 'company')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '人脸核验已完成，实名认证进入人工审核');

        $this->assertDatabaseHas('certifi_company', ['auth_user_id' => 7, 'status' => 3, 'auth_fail' => '']);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 3, 'certifi_type' => 'Mccert']);
        // Approval side effects belong to a certified personal identity only.
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'mccert-test-client']);
    }

    public function test_rejected_face_match_marks_the_native_attempt_failed_without_saving_the_video(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $session = self::sessionId('1');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        $this->fakeProviders(3);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 400)->assertJsonMissing(['number' => '11010519491231002X']);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 2]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 2, 'error' => '人脸核验未通过']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'mccert-test-client']);
        $this->assertSame([], glob($this->videoRoot.'/*') ?: []);
    }

    /** A personal-to-company application logs certifi_log.type = 3 but is a company attempt. */
    public function test_a_personal_to_company_attempt_is_verified_as_a_company_attempt(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        DB::table('configuration')->insert(['setting' => 'certifi_realname', 'value' => '1']);
        $session = self::sessionId('9');
        $this->createPendingAttempt($session, type: 3);
        $this->fakeProviders(1, 900);

        $this->assertSame($session, app(MccertVerification::class)->openSession(7, 2, [])['certify_id']);
        $this->acceptConsent($session, 'company');
        $this->verify($session, 'company')->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('certifi_company', ['auth_user_id' => 7, 'status' => 3]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'type' => 3, 'status' => 3, 'certifi_type' => 'Mccert']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'mccert-test-client']);
    }

    public function test_opening_the_form_updates_the_mccert_attempt_only_and_not_a_newer_unrelated_log(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $session = self::sessionId('a');
        $this->createPendingAttempt($session);
        // A later, unrelated certification log must not be touched by the Mccert form.
        DB::table('certifi_log')->insert([
            'uid' => 7, 'certifi_name' => 'Other Attempt', 'card_type' => 1, 'idcard' => '11010519491231002X', 'status' => 3,
            'type' => 1, 'certifi_type' => 'artificial', 'create_time' => time() + 5, 'invoice_id' => 0, 'notes' => 'keep me',
        ]);

        $opened = app(MccertVerification::class)->openSession(7, 1, []);

        $this->assertSame(200, $opened['status']);
        $this->assertSame($session, $opened['certify_id']);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4, 'certify_id' => $session]);
        $this->assertDatabaseHas('certifi_log', ['certifi_type' => 'Mccert', 'status' => 4, 'notes' => $opened['notes']]);
        $this->assertDatabaseHas('certifi_log', ['certifi_type' => 'artificial', 'status' => 3, 'notes' => 'keep me']);
    }

    public function test_opening_the_form_for_a_closed_attempt_changes_nothing(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        $this->createPendingAttempt(self::sessionId('b'));
        DB::table('certifi_person')->where('auth_user_id', 7)->update(['status' => 1]);
        DB::table('certifi_log')->where('certifi_type', 'Mccert')->update(['status' => 1]);

        $this->assertSame(409, app(MccertVerification::class)->openSession(7, 1, [])['status']);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 1, 'certify_id' => self::sessionId('b')]);
    }

    /** The verdict rule without HTTP: only an explicit match at or above the minimum passes. */
    public function test_the_verdict_rule_passes_an_explicit_match_at_or_above_the_minimum_only(): void
    {
        $provider = new MccertFaceProvider();
        $this->assertSame('passed', $provider->judge(['Validate_Result' => 1, 'Similarity' => 800], 800.0)['kind']);
        foreach ([[2, 999], [3, 999], [1, 799.99], [-1, 900], [4, 900]] as [$validation, $similarity]) {
            $this->assertSame('rejected', $provider->judge(['Validate_Result' => $validation, 'Similarity' => $similarity], 800.0)['kind'],
                "Validate_Result=$validation Similarity=$similarity");
        }
        foreach ([null, [], ['Validate_Result' => 'x', 'Similarity' => 900], ['Validate_Result' => 1], ['Validate_Result' => 1, 'Similarity' => 'INF']] as $malformed) {
            $this->assertSame('unavailable', $provider->judge($malformed, 800.0)['kind'], (string) json_encode($malformed));
        }
    }

    /** "Possibly the same person" is not an identification, however high the score is. */
    public function test_an_uncertain_match_never_passes(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        Log::spy();
        $session = self::sessionId('2');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        $this->fakeProviders(2, 999);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 2]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 2, 'error' => '人脸核验未通过']);
        Log::shouldHaveReceived('log')->withArgs(static fn (string $level, string $message, array $context): bool =>
            $context['reason'] === 'validate_result_2');
    }

    public function test_an_explicit_match_below_the_configured_minimum_is_rejected(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        Log::spy();
        $session = self::sessionId('3');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        $this->fakeProviders(1, 799.99);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 2]);
        Log::shouldHaveReceived('log')->withArgs(static fn (string $level, string $message, array $context): bool =>
            $context['reason'] === 'similarity_below_minimum' && $context['uid'] === 7);
    }

    public function test_the_similarity_minimum_is_configurable(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        DB::table('plugin')->where('name', 'Mccert')->update(['config' => json_encode([
            'ali_liveness_code' => 'fixture-live-code', 'ali_face_code' => 'fixture-face-code', 'similarity_min' => '700',
        ], JSON_THROW_ON_ERROR)]);
        $session = self::sessionId('4');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        $this->fakeProviders(1, 750);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 200);
    }

    public function test_a_provider_answer_without_a_similarity_is_retryable_and_logged_without_personal_data(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        Log::spy();
        $session = self::sessionId('5');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        $this->fakeProviders(1, null);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 503)->assertJsonMissing(['number']);

        // No decision means no change: the paid attempt stays pending and can be retried.
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 4]);
        $this->assertSame([], glob($this->videoRoot.'/*') ?: []);
        Log::shouldHaveReceived('log')->withArgs(static function (string $level, string $message, array $context): bool {
            return $level === 'warning' && $context['reason'] === 'similarity_missing'
                && !in_array('Fixture Person', $context, true) && !in_array('11010519491231002X', $context, true);
        });
    }

    public function test_an_unexpected_failure_is_logged_by_type_and_origin_without_its_message(): void
    {
        config(['app.url' => 'https://mccert.example.test']);
        Log::spy();
        $session = self::sessionId('6');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        // A private directory that cannot be created is a server-side fault, not the client's.
        file_put_contents($this->videoRoot.'/blocked', 'not a directory');
        $this->app->instance(MccertVerification::class, new MccertVerification($this->videoRoot.'/blocked/mccert'));
        $this->fakeProviders(1, 900);

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 503);

        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4]);
        Http::assertNothingSent();
        Log::shouldHaveReceived('log')->withArgs(static fn (string $level, string $message, array $context): bool =>
            $level === 'error' && $context['exception_type'] === RuntimeException::class
            && $context['reason'] === 'Private face video directory unavailable.'
            && preg_match('/\AMccertVerification\.php:[0-9]+\z/', (string) $context['origin']) === 1);
    }

    public function test_a_configuration_problem_is_reported_without_failing_the_pending_attempt(): void
    {
        $session = self::sessionId('7');
        $this->createPendingAttempt($session);
        $this->acceptConsent($session, 'personal');
        config(['app.url' => 'http://mccert.example.test']);
        Log::spy();
        Http::fake();

        $this->verify($session, 'personal')->assertOk()->assertJsonPath('status', 503);

        Http::assertNothingSent();
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4]);
        Log::shouldHaveReceived('log')->withArgs(static fn (string $level, string $message, array $context): bool =>
            $level === 'warning' && $context['reason'] === 'app_url_not_https' && $context['uid'] === 7);

        $problem = app(MccertVerification::class)->startSession(7, 1, []);
        $this->assertSame(503, $problem['status']);
        $this->assertSame('app_url_not_https', $problem['configuration_problem']);
    }

    public function test_the_plugin_form_leaves_the_attempt_pending_when_the_service_is_misconfigured(): void
    {
        $session = self::sessionId('8');
        $this->createPendingAttempt($session);
        config(['app.url' => 'http://mccert.example.test']);
        $request = Request::create('/verified?uid=7');
        $request->setUserResolver(static fn () => null);
        $this->app->instance('request', $request);
        $plugin = (new \ReflectionClass('certification\\mccert\\MccertPlugin'))->newInstanceWithoutConstructor();

        $html = $plugin->personal([]);

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('尚未完成配置', $html);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4]);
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

        $response = $this->get('/api/mccert/video/'.$token.'/webm/'.$expires.'/'.$signature)->assertOk();
        $this->assertSame('private-fixture-video', $response->streamedContent());
        $headers = $response->baseResponse->headers;
        $this->assertSame('video/webm', $headers->get('Content-Type'));
        // A face capture is for one provider fetch only: never public, never stored.
        $this->assertTrue($headers->hasCacheControlDirective('private'));
        $this->assertTrue($headers->hasCacheControlDirective('no-store'));
        $this->assertFalse($headers->hasCacheControlDirective('public'));
        $this->assertSame('0', (string) $headers->getCacheControlDirective('max-age'));
        $this->get('/api/mccert/video/'.$token.'/webm/'.(time() - 1).'/'.$signature)->assertNotFound();
        $this->get('/api/mccert/video/'.$token.'/webm/'.$expires.'/'.str_repeat('0', 64))->assertNotFound();
    }

    /** A session id in the exact shape startSession() issues (not named session(): that is the parent TestCase's method). */
    private static function sessionId(string $character): string
    {
        return str_repeat($character, 32);
    }

    /** A real upload with real bytes: the reported size and type alone prove nothing. */
    private function capture(): UploadedFile
    {
        return UploadedFile::fake()
            ->createWithContent('capture.webm', str_repeat("\x1a\x45\xdf\xa3webm-fixture-bytes", 160))
            ->mimeType('video/webm');
    }

    private function acceptConsent(string $session, string $type): void
    {
        $this->postJson('/mccert/consent', [
            'certify_id' => $session, 'type' => $type, 'consent' => '1',
        ], ['Authorization' => $this->authorization])->assertOk()->assertJsonPath('status', 200);
    }

    private function verify(string $session, string $type): \Illuminate\Testing\TestResponse
    {
        return $this->post('/mccert/verify', [
            'certify_id' => $session, 'type' => $type, 'video' => $this->capture(),
        ], ['Authorization' => $this->authorization, 'Accept' => 'application/json']);
    }

    private function fakeProviders(int $validateResult, ?float $similarity = null): void
    {
        Http::fake([
            self::LIVENESS_URL => Http::response([
                'status' => 'OK', 'result' => [
                    'passed' => true, 'motions' => [['passed' => true, 'score' => 0.9]], 'feature_image_id' => 'fixture-face',
                ],
            ]),
            self::LIVENESS_IMAGE_URL => Http::response(str_repeat('J', 1200), 200, ['Content-Type' => 'image/jpeg']),
            self::FACE_URL => Http::response(['error_code' => 0, 'result' => array_filter([
                'Validate_Result' => $validateResult, 'Similarity' => $similarity,
            ], static fn ($value) => $value !== null)]),
        ]);
    }

    /** The same columns CertificationSubmission writes, so MySQL's strict mode accepts the row. */
    private function insertInvoice(int $id, string $type, string $status): void
    {
        $now = time();
        DB::table('invoices')->insert([
            'id' => $id, 'uid' => 7, 'type' => $type, 'status' => $status, 'payment_status' => $status,
            'create_time' => $now, 'update_time' => $now, 'due_time' => $now, 'paid_time' => 0, 'last_capture_attempt' => 0,
            'subtotal' => '10.00', 'credit' => 0, 'tax' => 0, 'tax2' => 0, 'total' => '10.00', 'taxrate' => 0, 'taxrate2' => 0,
            'payment' => 'fixture_gateway', 'notes' => '', 'url' => 'verified?action=personal&step=authstart&type=Mccert',
        ]);
    }

    private function createPendingAttempt(string $session, int $type = 1, int $invoiceId = 0): void
    {
        $table = $type === 1 ? 'certifi_person' : 'certifi_company';
        // Every NOT NULL column of the native schema is supplied, as MySQL strict mode requires.
        $record = [
            'auth_user_id' => 7, 'auth_card_type' => 1, 'auth_real_name' => 'Fixture Person',
            'auth_card_number' => '11010519491231002X',
            'img_one' => '', 'img_two' => '', 'img_three' => '', 'status' => 4, 'certify_id' => $session,
            'auth_fail' => '', 'create_time' => time(), 'update_time' => time(),
        ];
        DB::table($table)->insert($type === 1 ? $record : $record + [
            'company_name' => 'Fixture Company', 'company_organ_code' => '91110000MA00000000',
        ]);
        DB::table('certifi_log')->insert([
            'uid' => 7, 'certifi_name' => 'Fixture Person', 'card_type' => 1,
            'idcard' => '11010519491231002X', 'status' => 4, 'type' => $type, 'certifi_type' => 'Mccert',
            'create_time' => time(), 'invoice_id' => $invoiceId, 'notes' => 'Mccert session created:'.$session.' at '.time(),
        ]);
    }
}
