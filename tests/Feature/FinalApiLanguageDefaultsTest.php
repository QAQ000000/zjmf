<?php

namespace Tests\Feature;

use App\Services\Logic\Upload;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\FinalApiOptionalEffects;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FinalApiLanguageDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__.'/../Fixtures/final_api_optional_defaults.php';
        $this->createProductEditTables(['configuration', 'user', 'clients', 'ticket', 'ticket_reply', 'system_log']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client', 'email' => 'owner@example.invalid']);
        DB::table('ticket')->insert([
            'id' => 41, 'tid' => 123456, 'uid' => 7, 'title' => 'Fixture ticket', 'token' => 'fixture-token',
        ]);
        $this->app->instance(Upload::class, Mockery::mock(Upload::class)
            ->shouldReceive('moveToList')->andReturn(['fixture.txt'])->getMock());
        $this->withoutExceptionHandling();
    }

    public static function missingRedirects(): iterable
    {
        foreach (['accountGetAccessToken', 'automaticGetAccessToken'] as $method) {
            yield $method.' missing' => [$method, []];
            yield $method.' empty' => [$method, ['redirect_url' => '']];
        }
    }

    #[DataProvider('missingRedirects')]
    public function test_missing_oauth_redirect_returns_the_existing_error_before_any_login_attempt(string $method, array $payload): void
    {
        $this->postJson('/api/oauth/'.$method, $payload)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '回调地址redirect_url 不能为空！')->assertJsonPath('data', []);
        $this->assertSame(0, DB::table('ticket_reply')->count());
    }

    public function test_valid_redirect_without_automatic_authorization_keeps_the_authentication_boundary(): void
    {
        $this->postJson('/api/oauth/automaticGetAccessToken', [
            'redirect_url' => 'https://client.example.invalid/callback', 'uid' => 7,
        ])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '自动授权Authorize Json Web Token 已失效！');
    }

    public static function invalidReplies(): array
    {
        return [
            'missing content' => [[]],
            'missing reference' => [['content' => 'Reply']],
            'unknown reference' => [['content' => 'Reply', 'id' => 999]],
            'wrong token' => [['content' => 'Reply', 'id' => 41, 'token' => 'wrong']],
        ];
    }

    #[DataProvider('invalidReplies')]
    public function test_invalid_ticket_reference_or_proof_cannot_write_a_reply(array $payload): void
    {
        $this->postJson('/api/ticket_reply', $payload)->assertOk()->assertJsonPath('status', 406);
        $this->assertSame(0, DB::table('ticket_reply')->count());
        $this->assertSame([], FinalApiOptionalEffects::$logs);
        $this->assertSame([], FinalApiOptionalEffects::$hooks);
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function notificationModes(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('notificationModes')]
    public function test_plain_api_controller_reads_the_admin_log_dictionary_and_preserves_reply_attachments(bool $sms): void
    {
        FinalApiOptionalEffects::$smsEnabled = $sms;
        $this->postJson('/api/ticket_reply', [
            'id' => 41, 'token' => 'fixture-token', 'content' => 'Reply [name]', 'attachment' => ['fixture.txt'],
        ])->assertOk()->assertJsonPath('status', 200);
        $reply = DB::table('ticket_reply')->sole();
        $this->assertSame(41, $reply->tid);
        $this->assertSame('Reply Fixture client', $reply->content);
        $this->assertSame('fixture.txt', $reply->attachment);
        $this->assertSame([$reply->id], FinalApiOptionalEffects::$replies);
        $template = get_system_langs()['Ticket_admin_reply'];
        $this->assertNotSame('Ticket_admin_reply', $template);
        $this->assertSame([[sprintf($template, 7, 41, 'Fixture ticket'), 7]], FinalApiOptionalEffects::$logs);
        $this->assertSame(['fixture.txt'], FinalApiOptionalEffects::$hooks['ticket_reply_admin']['attachment']);
        $this->assertCount($sms ? 2 : 1, FinalApiOptionalEffects::$notifications[0]);
        if ($sms) {
            $this->assertSame(['subject' => 'Fixture ticket'], json_decode(FinalApiOptionalEffects::$notifications[0][1]['data']['params'], true));
        }
        $this->assertSame(0, DB::transactionLevel());
    }
}
