<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class ClientActivityLogWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'client_activity_test_cookie',
        ]);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('status');
        });
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('activity_log', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['uid', 'activeid', 'type', 'type_data_id', 'create_time', 'port'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['usertype', 'description', 'user', 'ipaddr'] as $column) {
                $table->string($column)->default('');
            }
        });
        $defaults = [
            'uid' => 7, 'activeid' => 7, 'type' => 2, 'type_data_id' => 41,
            'create_time' => 1795737600, 'port' => 0, 'usertype' => 'Client',
            'description' => 'matching host operation', 'user' => 'test-client', 'ipaddr' => '127.0.0.1',
        ];
        foreach ([
            ['id' => 1, 'type' => 0, 'type_data_id' => 0, 'description' => 'account operation'],
            ['id' => 2, 'port' => 8443],
            ['id' => 3, 'usertype' => 'Sub-Account', 'activeid' => 71],
            ['id' => 4, 'usertype' => 'Sub-Account', 'activeid' => 71, 'type_data_id' => 42],
            ['id' => 5, 'usertype' => 'Sub-Account', 'activeid' => 71, 'type' => 1],
            ['id' => 6, 'usertype' => 'Admin'],
            ['id' => 7, 'uid' => 8, 'usertype' => 'Sub-Account', 'activeid' => 81],
            ['id' => 8, 'uid' => 8, 'activeid' => 8],
            ['id' => 9, 'activeid' => 8],
            ['id' => 10, 'usertype' => 'Sub-Account', 'activeid' => 71, 'type' => 0],
        ] as $row) {
            DB::table('activity_log')->insert(array_replace($defaults, $row));
        }
        $this->authenticate();
        $this->withoutExceptionHandling();
    }

    public static function hostIdParameters(): array
    {
        return ['published JavaScript' => ['hid'], 'internal view' => ['id']];
    }

    #[DataProvider('hostIdParameters')]
    public function test_host_logs_accept_both_callers_and_keep_owner_type_and_host_filters(string $parameter): void
    {
        $response = $this->getReadOnly('/user_logdcims?'.$parameter.'=41&uid=8')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2);
        $this->assertSame([3, 2], array_column($response->json('data.log_list'), 'id'));
        $response->assertJsonPath('data.log_list.1.ipaddr', '127.0.0.1:8443');
        $this->assertSame(['create_time', 'id', 'ipaddr', 'description', 'uid', 'user', 'port'],
            array_keys($response->json('data.log_list.0')));
    }

    public function test_host_logs_count_and_rows_apply_the_same_pagination_and_search_filters(): void
    {
        $response = $this->getReadOnly('/user_logdcims?hid=41&page=2&limit=1&orderby=id&sorting=ASC&keywords=matching')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2);
        $this->assertSame([3], array_column($response->json('data.log_list'), 'id'));
        $this->getReadOnly('/user_logdcims?hid=42')->assertOk()
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.log_list.0.id', 4);
        $this->getReadOnly('/user_logdcims?hid=999')->assertOk()
            ->assertJsonPath('data.count', 0)->assertJsonPath('data.log_list', []);
    }

    public static function visibilitySchemas(): array
    {
        return ['legacy schema' => [false, 2, [13]], 'structured visibility' => [true, 1, [2]]];
    }

    #[DataProvider('visibilitySchemas')]
    public function test_openapi_host_logs_apply_visibility_to_the_count_and_records(
        bool $structuredVisibility, int $count, array $ids,
    ): void {
        foreach ([11 => '[internal:supplier]matching log', 12 => "Cron_同步供应商' matching log", 13 => 'matching log'] as $id => $description) {
            DB::table('activity_log')->insert([
                'id' => $id, 'description' => $description, 'uid' => 7, 'activeid' => 7,
                'type' => 2, 'type_data_id' => 41, 'usertype' => 'Client', 'create_time' => 1795737600,
            ]);
        }
        if ($structuredVisibility) {
            Schema::table('activity_log', static fn (Blueprint $table) => $table->boolean('client_visible')->default(true));
            DB::table('activity_log')->where('id', 13)->update(['client_visible' => false]);
        }

        $response = $this->getReadOnly('/openapi/hosts/41/logs?keywords=matching&orderby=create_time&sorting=asc&page=1&limit=1')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', $count);
        $this->assertSame($ids, array_column($response->json('data.list'), 'id'));
    }

    public function test_missing_or_invalid_host_id_does_not_return_unscoped_logs(): void
    {
        foreach (['', '?hid=0', '?id=-1'] as $query) {
            $this->getReadOnly('/user_logdcims'.$query)->assertOk()
                ->assertJsonPath('status', 400)->assertJsonMissingPath('data.log_list');
        }
    }

    public function test_general_logs_support_missing_pagination_and_sort_fields_without_crossing_customer_boundaries(): void
    {
        $response = $this->getReadOnly('/user_logs?uid=8')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.count', 6);
        $this->assertSame([10, 9, 4, 3, 2, 1], array_column($response->json('data.log_list'), 'id'));
    }

    public function test_general_log_search_and_time_filters_apply_to_subaccounts_and_totals(): void
    {
        DB::table('activity_log')->where('id', 10)->update(['create_time' => 1]);
        $response = $this->getReadOnly('/user_logs?keywords=matching&search_time=1795737600&page=2&limit=2&orderby=id&sorting=ASC')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 4);
        $this->assertSame([4, 9], array_column($response->json('data.log_list'), 'id'));
    }

    public static function descriptionThemes(): array
    {
        return ['legacy hash routes' => [false], 'website routes' => [true]];
    }

    #[DataProvider('descriptionThemes')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_activity_log_descriptions_keep_exact_links_and_replacement_order(bool $website): void
    {
        define('VIEW_TEMPLATE_WEBSITE', $website);
        $note = 'Projection note: "basic" & 5 < 10';
        $escapedNote = 'Projection note: &quot;basic&quot; &amp; 5 &lt; 10';
        $references = [
            'Invoice ID:11', 'User ID:7', 'Host ID:41', 'Host ID:410', 'Order ID:90', 'Order ID:9',
            'Ticket ID:007', 'Ticket ID:007', 'Transaction ID:55', 'Unknown ID:3',
        ];
        DB::table('activity_log')->where('id', 2)->update([
            'description' => $note.' | '.implode(' | ', $references),
        ]);
        DB::table('activity_log')->where('id', 3)->update(['description' => 'Projection plain text']);

        $span = $website ? '' : ' class="el-link--inner" style="display: block;height: 24px;line-height: 24px;"';
        $wideSpan = $website ? '' : ' class="el-link--inner"  style="display: block;height: 24px;line-height: 24px;"';
        $orderSpan = $website ? '' : ' class="el-link--inner"';
        $link = static fn (string $href, string $label, string $attributes): string =>
            '<a class="el-link el-link--primary is-underline" href="'.$href.'"><span'.$attributes.'>'.$label.'</span></a>';
        $finance = $website ? '/billing' : '#/finance';
        $invoice = $link($finance, 'Invoice ID:11', $span);
        $user = $link($website ? '/details' : '#/personal-center', 'User ID:7', $span);
        $host = $link($website ? '/servicedetail?id=41' : '#/server/log?id=41', 'Host ID:41', $span);
        $shortOrder = $link($website ? '/billing' : '#/finance?id=9', 'Order ID:9', $orderSpan);
        $longOrder = $link($website ? '/billing' : '#/finance?id=90', $shortOrder.'0', $orderSpan);
        $ticketUrl = $website ? '/viewticket?tid=007' : '#/tickets/viewticket?tid=007';
        $ticket = $link($ticketUrl, $link($ticketUrl, 'Ticket ID:007', $wideSpan), $wideSpan);
        $transaction = $link($finance, 'Transaction ID:55', $wideSpan);
        $allReferences = implode(' | ', [
            $invoice, $user, $host, $host.'0', $longOrder, $shortOrder, $ticket, $ticket, $transaction, 'Unknown ID:3',
        ]);
        $hostReferences = $references;
        [$hostReferences[0], $hostReferences[1], $hostReferences[6], $hostReferences[7]] = [$invoice, $user, $ticket, $ticket];

        foreach ([
            ['/user_logs?', 'data.log_list', $escapedNote.' | '.$allReferences],
            ['/user_logdcims?hid=41&', 'data.log_list', $escapedNote.' | '.implode(' | ', $hostReferences)],
            ['/openapi/log/system?', 'data.log', $note.' | '.$allReferences],
        ] as [$url, $field, $description]) {
            $this->getReadOnly($url.'keywords=Projection&orderby=id&sorting=ASC')
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath($field.'.0.description', $description)
                ->assertJsonPath($field.'.1.description', 'Projection plain text');
        }
    }

    public function test_a_subaccount_token_keeps_the_same_customer_scope(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('status');
            $table->string('permissions');
        });
        DB::table('contacts')->insert(['id' => 71, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $this->authenticate(71);
        $response = $this->getReadOnly('/user_logdcims?hid=41&uid=8&contactid=81')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2);
        $this->assertSame([3, 2], array_column($response->json('data.log_list'), 'id'));
    }

    public function test_user_input_cannot_authenticate_an_anonymous_log_request(): void
    {
        $this->withHeader('Authorization', '');
        foreach (['/user_logs', '/user_logdcims?hid=41'] as $url) {
            $this->getReadOnly($url.(str_contains($url, '?') ? '&' : '?').'uid=7&contactid=71')
                ->assertOk()->assertJsonPath('status', 405);
        }
    }

    private function authenticate(int $contactId = 0): void
    {
        config(['zjmf.jwt_key' => str_repeat('client-log', 4)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'log-test', 'contactid' => $contactId],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function getReadOnly(string $url): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->getJson($url);
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }
}
