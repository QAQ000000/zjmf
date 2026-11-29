<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ContactWechatIdCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables(['activity_log', 'admin_log', 'clients', 'configuration', 'contacts', 'user']);
        DB::statement('CREATE UNIQUE INDEX contacts_wechat_id_unique ON contacts (wechat_id)');
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'contact-wechat-test-cookie',
        ]);
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'owner', 'email' => 'owner@example.test', 'status' => 1,
        ]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'owner', 'contactid' => 0]));
    }

    public function test_sequential_creates_can_leave_the_unique_wechat_id_unbound(): void
    {
        foreach (['first', 'second', 'third'] as $contact) {
            $email = $contact.'@example.test';
            $fields = $contact === 'third' ? ['wechat_id' => ''] : [];
            $this->saveContact($email, $fields)->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('contacts', ['uid' => 7, 'email' => $email, 'wechat_id' => null]);
        }

        $this->assertDatabaseCount('contacts', 3);
    }

    public function test_omitting_wechat_id_on_edit_preserves_the_existing_binding(): void
    {
        $email = 'bound@example.test';
        $this->saveContact($email, ['wechat_id' => '42'])->assertOk()->assertJsonPath('status', 200);
        $contactId = DB::table('contacts')->where('email', $email)->value('id');
        $this->assertDatabaseHas('contacts', ['id' => $contactId, 'wechat_id' => 42]);

        $this->saveContact($email, ['cid' => $contactId, 'username' => 'edited'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('contacts', ['id' => $contactId, 'username' => 'edited', 'wechat_id' => 42]);
    }

    public function test_explicit_empty_value_clears_an_existing_binding(): void
    {
        $email = 'clear@example.test';
        DB::table('contacts')->insert(['id' => 40, 'uid' => 7, 'email' => $email, 'wechat_id' => 42]);

        foreach (['', null] as $empty) {
            $this->saveContact($email, ['cid' => 40, 'wechat_id' => 2147483647])
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('contacts', ['id' => 40, 'wechat_id' => 2147483647]);

            $this->saveContact($email, ['cid' => 40, 'wechat_id' => $empty])
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('contacts', ['id' => 40, 'wechat_id' => null]);
        }
    }

    public static function invalidWechatIds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'fractional' => [1.5];
        yield 'non-numeric' => ['invalid'];
        yield 'boolean' => [true];
        yield 'array' => [[42]];
        yield 'outside signed SQL integer range' => ['2147483648'];
    }

    #[DataProvider('invalidWechatIds')]
    public function test_invalid_wechat_id_leaves_the_contact_unchanged(mixed $invalid): void
    {
        $email = 'bound@example.test';
        DB::table('contacts')->insert(['id' => 40, 'uid' => 7, 'email' => $email, 'username' => 'original', 'wechat_id' => 42]);

        $this->saveContact($email, ['cid' => 40, 'username' => 'edited', 'wechat_id' => $invalid])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('contacts', ['id' => 40, 'username' => 'original', 'wechat_id' => 42]);
    }

    private function saveContact(string $email, array $fields): TestResponse
    {
        return $this->postJson('/contacts/save', $fields + ['email' => $email, 'username' => 'contact']);
    }
}
