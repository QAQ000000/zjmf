<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThinkQuerySqlBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        Schema::create('sql_boundary', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('amount');
            $table->string('label')->nullable();
        });
        Schema::create('sql_secret', function (Blueprint $table): void {
            $table->id();
            $table->string('api_password');
        });
        DB::table('sql_boundary')->insert([
            ['id' => 1, 'uid' => 7, 'amount' => 12, 'label' => "quoted ' ? 中文"],
            ['id' => 2, 'uid' => 8, 'amount' => 34, 'label' => 'second'],
            ['id' => 3, 'uid' => 7, 'amount' => 0, 'label' => null],
        ]);
        DB::table('sql_secret')->insert(['id' => 1, 'api_password' => 'fixture-secret-must-not-leak']);
    }

    public static function implicitSqlInputs(): array
    {
        $subquery = '(SELECT api_password FROM shd_sql_secret WHERE id=1)';
        $escape = 'a.id`/**/OR/**/1=1#';
        return [
            'bare tautology' => ['where', ['1=1 OR 1=1']],
            'bare expression with bindings' => ['where', ['uid = ? OR 1=1', [999]]],
            'named raw shortcut' => ['where', ['uid = :uid', ['uid' => 7]]],
            'raw in array key' => ['where', [['a.id` OR 1=1#' => 999]]],
            'raw tuple column' => ['where', [[[$escape, '=', 999]]]],
            'qualified condition escape' => ['where', [$escape, '=', 999]],
            'qualified null escape' => ['whereNull', [$escape]],
            'qualified not null escape' => ['whereNotNull', [$escape]],
            'qualified in escape' => ['whereIn', [$escape, [999]]],
            'qualified not in escape' => ['whereNotIn', [$escape, [999]]],
            'qualified range escape' => ['whereBetween', [$escape, [1, 2]]],
            'qualified time escape' => ['whereBetweenTime', [$escape, 1, 2]],
            'qualified like escape' => ['whereLike', [$escape, '%']],
            'qualified or escape' => ['whereOr', [$escape, 999]],
            'or list escape' => ['where', ['uid|'.$escape, 999]],
            'projection subquery' => ['field', ['id,'.$subquery.' AS leak']],
            'projection array expression' => ['field', [['id', $subquery.' AS leak']]],
            'projection alias escape' => ['field', [['id' => 'leak` FROM shd_sql_secret#']]],
            'projection key escape' => ['field', [[$escape => 'leak']]],
            'projection comment' => ['field', ['id/**/FROM shd_sql_secret#']],
            'projection statement' => ['field', ['id; SELECT * FROM shd_sql_secret']],
            'projection exclusion escape' => ['field', [[$escape], true]],
            'scalar expression' => ['value', [$subquery.' AS leak']],
            'scalar qualified escape' => ['value', [$escape]],
            'column expression' => ['column', [$subquery.' AS leak']],
            'column qualified escape' => ['column', [$escape]],
            'column key escape' => ['column', ['id', $escape]],
            'aggregate escape' => ['sum', [$escape]],
            'field order escape' => ['orderField', [$escape, [1, 2]]],
            'group escape' => ['group', ['a.id,'.$subquery]],
            'having expression' => ['having', ['1=1 OR 1=1']],
            'alias escape' => ['alias', ['a` JOIN shd_sql_secret ON 1=1#']],
            'join alias escape' => ['leftJoin', [['sql_secret' => 'b`#'], 'a.id=b.id']],
            'boolean connector escape' => ['whereIn', ['a.id', [1], 'and 1=1 OR']],
            'unsupported exp operator' => ['where', ['a.id', 'exp', '1 OR 1=1']],
        ];
    }

    #[DataProvider('implicitSqlInputs')]
    public function test_implicit_sql_is_rejected_before_any_database_statement(string $method, array $arguments): void
    {
        $query = ThinkDbBridge::name('sql_boundary')->alias('a');
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $query->{$method}(...$arguments);
            $this->fail('Implicit SQL must not reach the database.');
        } catch (InvalidArgumentException) {
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame([1, 2, 3], ThinkDbBridge::name('sql_boundary')->order('id')->column('id'));
        $this->assertSame(3, DB::table('sql_boundary')->count());
    }

    public function test_attack_strings_are_bound_as_values_and_cannot_change_visibility(): void
    {
        $attack = "' OR 1=1; --";
        $query = ThinkDbBridge::name('sql_boundary')->alias('a')->where('a.uid', 999)->where('a.label', $attack);
        $this->assertSame([999, $attack], $query->getBuilder()->getBindings());
        $this->assertSame([], $query->select()->toArray());
        $this->assertSame([1, 3], ThinkDbBridge::name('sql_boundary')->where('uid', 7)->order('id')->column('id'));
    }

    public function test_safe_qualified_reserved_and_aliased_projections_keep_prefix_bindings_and_results(): void
    {
        $query = ThinkDbBridge::name('sql_boundary')->alias('a')->field(['a.id' => 'key', 'a.label as desc'])
            ->where('`a`.`uid`', 7)->where('a.amount', ['>=', 0], ['<=', 12])->order('a.id');
        $this->assertSame([['key' => 1, 'desc' => "quoted ' ? 中文"], ['key' => 3, 'desc' => null]], $query->select()->toArray());
        $this->assertSame([1, 3], ThinkDbBridge::name('sql_boundary')->alias('a')->where('a.uid', 7)->orderField('a.id', [1, 3])->column('a.id'));
        $this->assertSame(12, ThinkDbBridge::name('sql_boundary')->alias('a')->where('a.id', 1)->value('a.amount'));
        $this->assertSame(12, ThinkDbBridge::name('sql_boundary')->alias('a')->where('a.uid', 7)->sum('a.amount'));
        $this->assertSame([1 => "quoted ' ? 中文"], ThinkDbBridge::name('sql_boundary')->where('id', 1)->column('id,label'));
    }

    public function test_explicit_raw_queries_still_support_aggregate_aliases_and_parameter_binding(): void
    {
        $query = ThinkDbBridge::name('sql_boundary')->alias('a')->fieldRaw('a.uid, SUM(a.amount) + ? AS total', [1])
            ->whereRaw('a.uid = :uid AND a.amount >= :min', ['uid' => 7, 'min' => 0])->group('a.uid')->having('total', '>', 0);
        $this->assertSame([1, 7, 0, 0], $query->getBuilder()->getBindings());
        $this->assertEquals([['uid' => 7, 'total' => 13]], $query->select()->toArray());
        $this->assertSame(13, (int) ThinkDbBridge::name('sql_boundary')->where('uid', 7)->fieldRaw('SUM(amount) + ? AS total', [1])->value('total'));
        $this->assertSame([12, 34, 0], ThinkDbBridge::name('sql_boundary')->order('id')->fieldRaw('COALESCE(amount, ?) AS total', [9])->column('total'));
        $this->assertSame([1, 3], ThinkDbBridge::name('sql_boundary')->where(['uid' => 7])->order('id')->column('id'));
    }

    public function test_rendered_subqueries_keep_question_marks_quotes_and_mysql_sql_modes_as_data(): void
    {
        $connection = DB::connection();
        $original = $connection->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        foreach (['', 'NO_BACKSLASH_ESCAPES'] as $mode) {
            $connection->statement('SET SESSION sql_mode = ?', [$mode]);
            try {
                $value = "? \' OR 1=1 -- 中文";
                DB::table('sql_boundary')->where('id', 1)->update(['label' => $value]);
                $source = ThinkDbBridge::name('sql_boundary')->field('id,label')->where('uid', 7)->where('label', $value);
                $sql = $source->buildSql();
                $derived = \App\Support\ThinkQueryBuilder::fromSubquery($sql)->alias('d')
                    ->where(function ($query): void { $query->where('d.id', 1); });
                $this->assertSame([['id' => 1, 'label' => $value]], $derived->select()->toArray());
            } finally {
                $connection->statement('SET SESSION sql_mode = ?', [$original]);
            }
        }
    }

    public function test_rejected_conditions_cannot_be_reused_for_unfiltered_writes(): void
    {
        $query = ThinkDbBridge::name('sql_boundary');
        try { $query->where('1=1 OR 1=1'); } catch (InvalidArgumentException) {}
        $this->expectException(InvalidArgumentException::class);
        $query->update(['label' => 'must not change']);
    }
}
