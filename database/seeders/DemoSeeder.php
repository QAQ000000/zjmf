<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

final class DemoSeeder extends Seeder
{
    public const MANIFEST = 'demo_data_manifest';

    private const EMPTY_TABLES = [
        'clients', 'product_groups', 'products', 'pricing', 'orders', 'host',
        'invoices', 'invoice_items', 'accounts', 'credit', 'ticket', 'ticket_reply', 'news_menu', 'news',
    ];

    public function run(#[\SensitiveParameter] string $password): array
    {
        if (!app()->environment(['local', 'testing', 'e2e'])) {
            throw new LogicException('测试数据仅允许在 local、testing 或 e2e 环境创建。');
        }
        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new LogicException('请提供 8 至 72 字节的测试客户密码。');
        }
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new LogicException('测试数据包需要已完整安装的 MySQL 数据库。');
        }
        $lock = 'zjmf-demo:'.sha1($connection->getDatabaseName().'|'.$connection->getTablePrefix());
        if ((int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired !== 1) {
            throw new LogicException('另一个进程正在创建测试数据。');
        }
        try {
            return $this->seedInstalledDatabase($password);
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }

    private function seedInstalledDatabase(#[\SensitiveParameter] string $password): array
    {
        foreach (['configuration', 'migrations', 'user', ...self::EMPTY_TABLES] as $table) {
            if (!Schema::hasTable($table)) {
                throw new LogicException('请先在独立空库执行完整的 zjmf:install。');
            }
        }
        $migrator = app('migrator');
        $migrations = array_keys($migrator->getMigrationFiles(database_path('migrations')));
        if (array_diff($migrations, $migrator->getRepository()->getRan())) {
            throw new LogicException('数据库存在未执行的迁移，请先完成升级。');
        }
        $existing = DB::table('configuration')->where('setting', self::MANIFEST)->value('value');
        if ($existing !== null) {
            $manifest = json_decode($existing, true, flags: JSON_THROW_ON_ERROR);
            return ['already_seeded' => true, 'data' => $manifest];
        }
        foreach (self::EMPTY_TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new LogicException("{$table} 已有业务数据，请使用新安装的独立测试库。");
            }
        }
        $manifest = (new DemoDataset())->seed($password);
        $manifest = ['version' => 1, 'created_at' => time()] + $manifest;
        updateConfiguration(self::MANIFEST, json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return ['already_seeded' => false, 'data' => $manifest];
    }
}
