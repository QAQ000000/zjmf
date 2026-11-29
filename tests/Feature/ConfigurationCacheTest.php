<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ConfigurationCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::connection()->setTablePrefix('shd_');
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
            $table->integer('create_time')->nullable();
            $table->integer('update_time')->nullable();
        });
        DB::table('configuration')->insert([
            ['setting' => 'company_name', 'value' => 'Example Cloud'],
            ['setting' => 'email_subject', 'value' => ''],
        ]);
    }

    public function test_mixed_bulk_and_scalar_reads_share_one_query_across_the_request(): void
    {
        Route::get('/api/__test/site-configuration/request', function () {
            $reads = [];
            for ($i = 0; $i < 12; $i++) {
                $reads[] = configuration('company_name');
                $reads[] = configuration(['company_name', 'email_subject', 'missing']);
            }
            return response()->json([
                'reads' => $reads,
                'unconfigured' => configuration('missing'),
                'fallback' => cmf_get_conf('missing', 'fallback'),
                'empty' => cmf_get_conf('email_subject', 'fallback'),
            ]);
        });

        DB::enableQueryLog();
        $this->getJson('/api/__test/site-configuration/request')
            ->assertOk()
            ->assertJsonPath('reads.0', 'Example Cloud')
            ->assertJsonPath('reads.23', ['company_name' => 'Example Cloud', 'email_subject' => ''])
            ->assertJsonPath('unconfigured', null)
            ->assertJsonPath('fallback', 'fallback')
            ->assertJsonPath('empty', '');
        $this->assertCount(1, $this->configurationSelects());
    }

    public function test_helper_and_direct_table_writes_take_effect_and_rollback_does_not_publish_values(): void
    {
        $this->assertSame('Example Cloud', configuration('company_name'));
        $this->assertTrue(updateConfiguration('company_name', 'Saved by the helper'));
        $this->assertSame('Saved by the helper', configuration('company_name'));

        DB::table('configuration')->where('setting', 'company_name')->update(['value' => 'Saved directly']);
        $this->assertSame('Saved directly', configuration('company_name'));
        DB::table('configuration')->where('setting', 'email_subject')->delete();
        $this->assertNull(configuration('email_subject'));
        DB::table('configuration')->insert(['setting' => 'email_subject', 'value' => 'Added directly']);
        $this->assertSame('Added directly', configuration('email_subject'));

        DB::beginTransaction();
        try {
            updateConfiguration('company_name', 'Uncommitted');
            $this->assertSame('Uncommitted', configuration('company_name'));
        } finally {
            DB::rollBack();
        }
        $this->assertSame('Saved directly', configuration('company_name'));

        DB::transaction(function (): void {
            updateConfiguration('company_name', 'Committed');
            $this->assertSame('Committed', configuration('company_name'));
        });
        $this->assertSame('Committed', configuration('company_name'));
    }

    public function test_reads_within_a_request_transaction_reuse_config_and_see_savepoint_rollback(): void
    {
        Route::get('/api/__test/site-configuration/transaction', function () {
            return DB::transaction(function () {
                $before = configuration('company_name');
                $same = configuration(['company_name'])['company_name'];
                DB::beginTransaction();
                try {
                    DB::table('configuration')->where('setting', 'company_name')->update(['value' => 'Uncommitted']);
                    $temporary = configuration('company_name');
                } finally {
                    DB::rollBack();
                }

                return response()->json([$before, $same, $temporary, configuration('company_name')]);
            });
        });

        DB::enableQueryLog();
        $this->getJson('/api/__test/site-configuration/transaction')->assertOk()
            ->assertExactJson(['Example Cloud', 'Example Cloud', 'Uncommitted', 'Example Cloud']);
        $this->assertCount(3, $this->configurationSelects());
    }

    public function test_login_captcha_cookie_override_is_applied_to_scalar_reads_only(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'is_captcha', 'value' => '0'],
            ['setting' => 'login_error_max_num', 'value' => '2'],
            ['setting' => 'login_error_switch', 'value' => '1'],
        ]);

        $request = Request::create('/login', cookies: ['login_error_log' => '3']);
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(static fn () => $route);
        $this->app->instance('request', $request);

        $this->assertSame(1, configuration('is_captcha'));
        $this->assertSame(['is_captcha' => '0'], configuration(['is_captcha']));
        $request->cookies->set('login_error_log', '2');
        $this->assertSame('0', configuration('is_captcha'));
    }

    private function configurationSelects(): array
    {
        return array_filter(DB::getQueryLog(), static fn (array $entry): bool =>
            preg_match('/^select\b.*\bfrom\s+["`]?(?:shd_)?configuration\b/i', $entry['query']) === 1);
    }
}
