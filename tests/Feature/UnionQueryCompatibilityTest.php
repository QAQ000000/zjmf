<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\db\Query;

class UnionQueryCompatibilityTest extends TestCase
{
    private string $originalPrefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->originalPrefix = DB::connection()->getTablePrefix();
        DB::connection()->setTablePrefix('compat_');
        Schema::create('union_rows', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('supplier_a');
            $table->integer('supplier_b');
            $table->integer('enabled');
            $table->string('label');
        });
        DB::table('union_rows')->insert([
            ['id' => 1, 'supplier_a' => 101, 'supplier_b' => 0, 'enabled' => 1, 'label' => "quoted ' 中文 ?"],
            ['id' => 2, 'supplier_a' => 0, 'supplier_b' => 102, 'enabled' => 1, 'label' => 'manual'],
            ['id' => 3, 'supplier_a' => 101, 'supplier_b' => 102, 'enabled' => 1, 'label' => 'shared'],
            ['id' => 4, 'supplier_a' => 0, 'supplier_b' => 102, 'enabled' => 0, 'label' => 'disabled'],
            ['id' => 5, 'supplier_a' => 999, 'supplier_b' => 0, 'enabled' => 1, 'label' => 'other'],
        ]);
    }

    protected function tearDown(): void
    {
        DB::connection()->setTablePrefix($this->originalPrefix);
        parent::tearDown();
    }

    public function test_typed_callback_can_change_table_after_selecting_fields_and_preserves_bindings(): void
    {
        $query = ThinkDbBridge::name('union_rows')->alias('a')->field('a.id,a.label')
            ->where('a.label', "quoted ' 中文 ?")
            ->union(function (Query $query) {
                $query->field('b.id,b.label')->name('UnionRows as b')->where('b.label', 'manual');
            })->order('id');

        $this->assertSame(["quoted ' 中文 ?", 'manual'], $query->getBuilder()->getBindings());
        $this->assertSame([
            ['id' => 1, 'label' => "quoted ' 中文 ?"],
            ['id' => 2, 'label' => 'manual'],
        ], $query->select()->toArray());
    }

    public function test_union_callback_inherits_table_but_not_base_conditions_or_selected_columns(): void
    {
        $query = ThinkDbBridge::name('union_rows')->field('id')->where('supplier_a', 101)
            ->union(function (Query $query) {
                $query->field('id')->where('supplier_b', 102)->where('enabled', 1);
            })->order('id');
        $this->assertSame([1, 2, 3], $this->ids($query));
    }

    public function test_union_removes_duplicates_and_union_all_retains_them_in_counts_and_rows(): void
    {
        $this->assertSame(3, $this->combined()->count());
        $this->assertSame([1, 2, 3], $this->ids($this->combined()->order('id')));
        $this->assertSame(4, $this->combined(true)->count());
        $this->assertSame([1, 2, 3, 3], $this->ids($this->combined(true)->order('id')));
    }

    public static function paginationOrders(): array
    {
        return ['page then limit' => [true], 'limit then page' => [false]];
    }

    #[DataProvider('paginationOrders')]
    public function test_sorting_and_pagination_apply_to_the_combined_result(bool $pageFirst): void
    {
        $query = $this->combined()->order('id');
        if ($pageFirst) {
            $query->page(2)->limit(2);
        } else {
            $query->limit(2)->page(2);
        }
        $this->assertSame([3], $this->ids($query));
    }

    public function test_order_before_union_still_sorts_the_combined_result(): void
    {
        $query = ThinkDbBridge::name('union_rows')->field('id')->where('id', 3)->order('id')
            ->union(function (Query $query) {
                $query->field('id')->where('id', 1);
            });
        $this->assertSame([1, 3], $this->ids($query));
    }

    public function test_raw_sql_and_array_branches_resolve_legacy_table_tokens(): void
    {
        $query = ThinkDbBridge::name('union_rows')->field('id')->where('id', 1)
            ->union([
                'select id from __UNION_ROWS__ where id = 2',
                function (Query $query) {
                    $query->field('id')->where('id', 3);
                },
            ])->union(null)->union([])->order('id');
        $this->assertSame([1, 2, 3], $this->ids($query));
    }

    public function test_last_union_type_applies_to_all_branches_as_in_thinkphp(): void
    {
        $branch = static function (Query $query) {
            $query->field('id')->where('id', 1);
        };
        $all = ThinkDbBridge::name('union_rows')->field('id')->where('id', 1)
            ->union($branch)->unionAll($branch);
        $distinct = ThinkDbBridge::name('union_rows')->field('id')->where('id', 1)
            ->unionAll($branch)->union($branch);
        $this->assertSame([1, 1, 1], $this->ids($all));
        $this->assertSame([1], $this->ids($distinct));
    }

    public function test_name_retains_existing_filters_and_bindings_with_and_without_aliases(): void
    {
        $query = ThinkDbBridge::name('unused')->field('id')->where('id', 2)->name('UnionRows');
        $this->assertSame([2], $this->ids($query));
        $this->assertSame([2], $query->getBuilder()->getBindings());
    }

    public function test_multi_field_equality_is_grouped_for_positional_and_associative_filters(): void
    {
        $this->assertSame([2, 3], $this->ids(ThinkDbBridge::name('union_rows')
            ->where('enabled', 1)->where('supplier_a|supplier_b', 102)->order('id')));
        $this->assertSame([2, 3], $this->ids(ThinkDbBridge::name('union_rows')
            ->where(['enabled' => 1, 'supplier_a|supplier_b' => 102])->order('id')));
        foreach ([false, true] as $associative) {
            $query = ThinkDbBridge::name('union_rows')->where('enabled', 1)
                ->where(function (Query $nested) use ($associative) {
                    $nested->where('id', 1);
                    if ($associative) {
                        $nested->whereOr(['supplier_a|supplier_b' => 102]);
                    } else {
                        $nested->whereOr('supplier_a|supplier_b', 102);
                    }
                })->order('id');
            $this->assertSame([1, 2, 3], $this->ids($query));
        }
    }

    private function combined(bool $all = false): ThinkQueryBuilder
    {
        return ThinkDbBridge::name('union_rows')->field('id')->where('supplier_a', 101)
            ->union(function (Query $query) {
                $query->field('id')->where('supplier_b', 102)->where('enabled', 1);
            }, $all);
    }

    private function ids(ThinkQueryBuilder $query): array
    {
        return array_column($query->select()->toArray(), 'id');
    }
}
