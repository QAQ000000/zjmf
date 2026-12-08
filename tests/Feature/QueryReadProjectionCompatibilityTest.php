<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class QueryReadProjectionCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        Schema::create('query_projection_fixture', static function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('group_id');
            $table->string('label')->nullable();
            $table->integer('amount');
        });
        DB::table('query_projection_fixture')->insert([
            ['id' => 1, 'group_id' => 1, 'label' => '', 'amount' => 0],
            ['id' => 2, 'group_id' => 1, 'label' => 'quoted ? 中文', 'amount' => 3],
            ['id' => 3, 'group_id' => 2, 'label' => null, 'amount' => 5],
            ['id' => 4, 'group_id' => 2, 'label' => 'last', 'amount' => 7],
        ]);
    }

    public function test_named_raw_bindings_keep_repeated_placeholders_and_false_zero_blank_null(): void
    {
        $query = ThinkDbBridge::name('query_projection_fixture')
            ->whereRaw('id >= :min AND (label = :label OR id = :min)', ['min' => 1, 'label' => 'quoted ? 中文'])
            ->whereRaw('(amount >= :zero AND label <> :missing)', ['zero' => false, 'missing' => null]);

        $this->assertSame([1, 'quoted ? 中文', 1, false, null], $query->getBuilder()->getBindings());
        $this->assertSame([], $query->select()->toArray());
        $this->assertSame([1, 2], array_column(ThinkDbBridge::name('query_projection_fixture')
            ->where('amount', ['egt', 0], ['elt', 3])->whereNotNull('label')->order('id')->select()->toArray(), 'id'));
        $this->assertSame(['<>'], ThinkDbBridge::name('query_projection_fixture')
            ->where('label', '<>', null)->getBuilder()->getBindings());
        $this->assertSame([1], array_column(ThinkDbBridge::name('query_projection_fixture')
            ->where(['amount' => 0, 'label' => ''])->select()->toArray(), 'id'));
    }

    public function test_scalar_and_column_projections_keep_raw_values_and_do_not_apply_row_callbacks(): void
    {
        $callbacks = 0;
        $query = static fn () => ThinkDbBridge::name('query_projection_fixture')->order('id')
            ->withAttr('label', static function ($value) use (&$callbacks) {
                $callbacks++;
                return 'mapped';
            });

        $this->assertSame('', $query()->where('id', 1)->value('label', 'fallback'));
        $this->assertSame('fallback', $query()->where('id', 3)->value('label', 'fallback'));
        $this->assertSame(0, $query()->where('id', 1)->value('amount', 99));
        $this->assertSame('fallback', $query()->where('id', 99)->value('label', 'fallback'));
        $this->assertSame(3, $query()->where('id', 2)->fieldRaw('COALESCE(amount, 0) as selected_amount')->value('selected_amount'));
        $this->assertSame([1 => '', 2 => 'quoted ? 中文', 3 => null, 4 => 'last'], $query()->column('id,label'));
        $this->assertSame([1 => '', 2 => 'quoted ? 中文', 3 => null, 4 => 'last'], $query()->column('label', 'id'));
        $this->assertSame([2 => ['id' => 2, 'label' => 'quoted ? 中文']], $query()->where('id', 2)->column('id,label', 'id'));
        $this->assertSame([0, 3, 5, 7], $query()->fieldRaw('COALESCE(amount, 0) as selected_amount')->column('selected_amount'));
        $this->assertSame(0, $callbacks);
    }

    public function test_fetch_sql_keeps_result_shapes_and_bindings_without_executing_selects(): void
    {
        $query = ThinkDbBridge::name('query_projection_fixture')->where('label', 'quoted ? 中文')->page(2)->limit(2)->fetchSql();
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $sql = $query->select();
            $this->assertIsString($sql);
            $this->assertSame(['sql' => $sql], $query->find());
            $this->assertSame(['quoted ? 中文'], $query->getBuilder()->getBindings());
            $this->assertStringContainsString('limit 2 offset 2', $sql);
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_grouped_count_does_not_replace_selected_aliases_bindings_or_pending_page(): void
    {
        $query = ThinkDbBridge::name('query_projection_fixture')->fieldRaw('group_id, SUM(amount) + ? as total', [1])
            ->group('group_id')->order('group_id')->page(2, 1);
        $query->getBuilder()->havingRaw('total > ?', [2]);
        $columns = $query->getBuilder()->columns;
        $bindings = $query->getBuilder()->getBindings();

        $this->assertSame(2, $query->count());
        $this->assertSame($columns, $query->getBuilder()->columns);
        $this->assertSame($bindings, $query->getBuilder()->getBindings());
        $this->assertSame([['group_id' => 2, 'total' => '13']], $query->select()->toArray());
        $this->assertSame(2, $query->count());
        $this->assertSame([['group_id' => 2, 'total' => '13']], $query->select()->toArray());
    }
}
