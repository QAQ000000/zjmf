<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ThinkQueryWriteGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('query_write_fixture', static function (Blueprint $table): void {
            $table->id();
            $table->string('label');
        });

        DB::table('query_write_fixture')->insert([
            ['id' => 1, 'label' => 'first'],
            ['id' => 2, 'label' => 'second'],
        ]);
    }

    public static function malformedConditions(): array
    {
        return [
            'flat list' => [['id', 1]],
            'incomplete tuple' => [[['id']]],
            'surplus tuple member' => [[['id', '=', 1, ['label', '=', 'first']]]],
            'unsupported tuple boolean' => [[['id', '=', 1, 'XOR']]],
            'empty mapped comparison' => [['id' => []]],
            'mixed with valid condition' => [['label' => 'first', 'id']],
        ];
    }

    #[DataProvider('malformedConditions')]
    public function test_malformed_where_arrays_are_rejected_before_modifying_the_query(array $conditions): void
    {
        $query = ThinkDbBridge::name('query_write_fixture');

        try {
            $query->where($conditions);
            $this->fail('Expected malformed conditions to be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertEmpty($query->getBuilder()->wheres);
        }
    }

    public static function unfilteredWrites(): array
    {
        return [
            'bare update' => ['update', [['label' => 'changed']], false],
            'empty-where update' => ['update', [['label' => 'changed']], true],
            'bare delete' => ['delete', [], false],
            'empty-where delete' => ['delete', [], true],
            'bare field update' => ['setField', ['label', 'changed'], false],
            'bare add' => ['setInc', ['id'], false],
            'bare subtract' => ['setDec', ['id'], false],
        ];
    }

    #[DataProvider('unfilteredWrites')]
    public function test_writes_require_conditions(string $method, array $arguments, bool $emptyWhere): void
    {
        $this->expectException(InvalidArgumentException::class);

        DB::connection()->pretend(static function () use ($method, $arguments, $emptyWhere): void {
            $query = ThinkDbBridge::name('query_write_fixture');
            if ($emptyWhere) {
                $query->where([]);
            }
            $query->{$method}(...$arguments);
        });
    }

    public function test_explicit_conditions_and_primary_key_writes_remain_supported(): void
    {
        $this->assertSame(1, ThinkDbBridge::name('query_write_fixture')
            ->where(['id' => 1])->update(['label' => 'changed']));
        $this->assertSame(['changed', 'second'], DB::table('query_write_fixture')->orderBy('id')->pluck('label')->all());

        $this->assertSame(1, ThinkDbBridge::name('query_write_fixture')
            ->update(['id' => 2, 'label' => 'updated by key']));
        $this->assertSame(['changed', 'updated by key'], DB::table('query_write_fixture')->orderBy('id')->pluck('label')->all());

        $this->assertSame(1, ThinkDbBridge::name('query_write_fixture')->delete([1]));
        $this->assertSame(1, ThinkDbBridge::name('query_write_fixture')
            ->where([['id', 'in', [2]], 'label' => ['=', 'updated by key']])->delete());
        $this->assertSame(0, DB::table('query_write_fixture')->count());
    }

    public function test_invoice_visibility_update_is_scoped_to_the_client(): void
    {
        Schema::create('invoice_user_hide', static function (Blueprint $table): void {
            $table->unsignedInteger('uid')->primary();
            $table->string('hide');
        });

        invoice_user_hide(['uid' => 1, 'hide' => 'original']);
        invoice_user_hide(['uid' => 2, 'hide' => 'other']);
        invoice_user_hide(['uid' => 1, 'hide' => 'changed']);

        $this->assertSame(['changed', 'other'], DB::table('invoice_user_hide')->orderBy('uid')->pluck('hide')->all());
    }

    public function test_legacy_four_element_where_tuples_preserve_outer_and_semantics(): void
    {
        DB::table('query_write_fixture')->insert([
            ['id' => 3, 'label' => 'first in another group'],
        ]);

        $rows = ThinkDbBridge::name('query_write_fixture')
            ->where([
                ['id', 'in', [1, 2], 'AND'],
                ['label|id', 'like', '%first%', 'OR'],
            ])
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $this->assertSame([1], array_column($rows, 'id'));
    }
}
