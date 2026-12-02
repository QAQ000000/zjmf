<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThinkQueryGroupingTest extends TestCase
{
    public static function groupingDatabases(): array
    {
        return ['SQLite' => [false], 'strict MySQL 5.7' => [true]];
    }

    #[DataProvider('groupingDatabases')]
    public function test_grouped_list_counts_all_matching_rows_in_sql(bool $mysql): void
    {
        if ($mysql) {
            $this->useStrictMysql();
        }

        Schema::create('group_orders', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('uid');
            $table->string('notes')->default('');
        });
        Schema::create('group_order_items', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('order_id');
            $table->unsignedInteger('amount');
        });

        $orders = ThinkDbBridge::name('group_orders');
        $orders->insertAll([
            ['id' => 1, 'uid' => 7],
            ['id' => 2, 'uid' => 7],
            ['id' => 3, 'uid' => 9],
            ['id' => 4, 'uid' => 7],
        ]);
        ThinkDbBridge::name('group_order_items')->insertAll([
            ['order_id' => 1, 'amount' => 2],
            ['order_id' => 1, 'amount' => 3],
            ['order_id' => 2, 'amount' => 1],
            ['order_id' => 3, 'amount' => 9],
        ]);

        $matching = static fn () => ThinkDbBridge::name('group_orders')
            ->alias('o')->leftJoin('group_order_items i', 'i.order_id = o.id')->where('o.uid', 7);

        DB::enableQueryLog();
        try {
            $this->assertSame(3, $matching()->group('o.id')->order('o.id')->page(2, 1)->count());
            [$countQuery] = DB::getQueryLog();
            $this->assertStringContainsString('count(*) as aggregate from (select 1', str_replace(['`', '"'], '', $countQuery['query']));
            $this->assertSame([7], $countQuery['bindings']);
        } finally {
            DB::disableQueryLog();
        }

        $list = $matching()->fieldRaw('o.id as order_key, SUM(i.amount) + ? as total', [1])
            ->group('order_key')->order('order_key')->page(2, 1);
        $list->getBuilder()->havingRaw('total >= ?', [2]);
        $this->assertSame(2, $list->count());
        $this->assertSame([2], array_map('intval', array_column($list->select()->toArray(), 'order_key')));
        $this->assertSame(2, $list->count());

        $this->assertSame(1, ThinkDbBridge::name('group_orders')->update(['id' => 2, 'notes' => 'updated']));
        $this->assertSame(1, ThinkDbBridge::name('group_orders')->where('id', 2)->setField('notes', ''));
        $this->assertSame(1, ThinkDbBridge::name('group_orders')->delete(4));
        $this->assertSame(['', '', ''], DB::table('group_orders')->orderBy('id')->pluck('notes')->all());
        $this->assertSame(2, $matching()->group('o.id')->count());
    }

    private function useStrictMysql(): void
    {
        $socket = getenv('ZJMF_STRICT_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_STRICT_TEST_MYSQL_SOCKET to a disposable MySQL 5.7 instance.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));

        $user = getenv('ZJMF_STRICT_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_STRICT_TEST_MYSQL_PASSWORD') ?: '';
        $admin = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $this->assertStringStartsWith('5.7.', (string) $admin->getAttribute(PDO::ATTR_SERVER_VERSION));
        $database = 'zjmf_strict_test_'.bin2hex(random_bytes(8));
        $admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');

        $this->beforeApplicationDestroyed(static function () use ($admin, $database): void {
            DB::purge('strict_mysql_test');
            $admin->exec('DROP DATABASE `'.$database.'`');
        });
        config([
            'database.default' => 'strict_mysql_test',
            'database.connections.strict_mysql_test' => [
                'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY'],
            ],
        ]);
        $this->assertSame('ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES', DB::scalar('SELECT @@SESSION.sql_mode'));
    }
}
