<?php

namespace Tests\Feature;

use App\Support\ThinkQueryBuilder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ThinkQueryResponsibilityCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        Schema::create('query_responsibilities', static function (Blueprint $table): void {
            $table->integer('id');
            $table->integer('amount');
            $table->integer('stamp');
            $table->string('label')->nullable();
        });
        DB::table('query_responsibilities')->insert([
            ['id' => 1, 'amount' => 5, 'stamp' => 100, 'label' => null],
            ['id' => 2, 'amount' => 8, 'stamp' => 200, 'label' => 'two'],
            ['id' => 3, 'amount' => 12, 'stamp' => 300, 'label' => 'three'],
            ['id' => 4, 'amount' => 20, 'stamp' => 400, 'label' => 'four'],
        ]);
    }

    public function test_nested_conditions_and_time_filters_still_call_original_protected_overrides(): void
    {
        $query = new class('query_responsibilities') extends ThinkQueryBuilder {
            public static array $conditions = [];
            public array $timeBounds = [];
            protected function applyWhere(string $col, string $op, mixed $val, string $boolean = 'and'): void
            {
                self::$conditions[] = [$col, $op, $val, $boolean, static::class];
                parent::applyWhere($col, $op, $val, $boolean);
            }
            protected function normalizeTimeBound(mixed $value): int
            {
                $this->timeBounds[] = $value;
                return match ($value) { 'start' => 150, 'end' => 350, default => parent::normalizeTimeBound($value) };
            }
        };
        $query::$conditions = [];

        $this->assertSame($query, $query->where('id|amount', '>=', 3));
        $query->whereOr([['id', '=', 1], ['amount', '=', 8]])->whereTime('stamp', 'between', ['start', 'end']);

        $this->assertSame([1, 2, 3, 4], $query->order('id')->column('id'));
        $this->assertSame(['start', 'end'], $query->timeBounds);
        $this->assertSame(['id|amount', 'id', 'amount', 'id', 'amount'], array_column($query::$conditions, 0));
        $this->assertSame(['and', 'and', 'or', 'or', 'or'], array_column($query::$conditions, 3));
        $this->assertSame([$query::class], array_values(array_unique(array_column($query::$conditions, 4))));
    }

    public function test_cursor_is_lazy_and_result_callbacks_keep_order_and_the_original_override(): void
    {
        $query = new class('query_responsibilities') extends ThinkQueryBuilder {
            public array $mapped = [];
            protected function applyWithAttr(array $row): array
            {
                $this->mapped[] = $row['id'];
                return parent::applyWithAttr($row) + ['via_original' => true];
            }
        };
        $query->where('id', '<=', 2)->order('id')->withAttr([
            'amount' => static fn ($value) => $value * 2,
            'label' => static fn ($value, $row) => $row['amount'].':'.($value ?? 'missing'),
        ]);
        $cursor = $query->cursor();
        $this->assertSame([], $query->mapped);
        $this->assertSame(['id' => 1, 'amount' => 10, 'stamp' => 100, 'label' => '10:missing', 'via_original' => true], $cursor->current());
        $this->assertSame([1], $query->mapped);
        $cursor->next();
        $this->assertSame('16:two', $cursor->current()['label']);
        $this->assertSame([1, 2], $query->mapped);
    }

    public function test_shallow_clone_keeps_shared_builder_and_separate_pending_pagination_values(): void
    {
        $original = (new ThinkQueryBuilder('query_responsibilities'))->order('id')->page(2)->limit(1);
        $copy = clone $original;
        $copy->page(1, 2);

        $this->assertSame($original->getBuilder(), $copy->getBuilder());
        $this->assertSame([1, 2], array_column($copy->select()->toArray(), 'id'));
        $this->assertSame([2], array_column($original->select()->toArray(), 'id'));
        $this->assertSame([1, 2], array_column($copy->select()->toArray(), 'id'));
    }

    public function test_subquery_factory_keeps_subclass_identity_without_calling_its_constructor(): void
    {
        $prototype = new class('query_responsibilities') extends ThinkQueryBuilder {
            public static int $constructions = 0;
            public function __construct(string $table, ?\Illuminate\Database\Query\Builder $query = null)
            {
                self::$constructions++;
                parent::__construct($table, $query);
            }
        };
        $subquery = $prototype::fromSubquery('(select id, amount from query_responsibilities where id <= 2)');

        $this->assertInstanceOf($prototype::class, $subquery);
        $this->assertSame(1, $prototype::$constructions);
        $this->assertSame([1, 2], $subquery->alias('legacy')->order('id')->column('id'));
    }
}
