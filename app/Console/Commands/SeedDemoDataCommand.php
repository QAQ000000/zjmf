<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use LogicException;

final class SeedDemoDataCommand extends Command
{
    protected $signature = 'zjmf:seed-demo
        {--password= : Password for the demo customer accounts}
        {--json : Print the generated record IDs as JSON}';

    protected $description = 'Add optional demo data to a newly installed local/test database';

    public function handle(DemoSeeder $seeder): int
    {
        $password = (string) ($this->option('password') ?? '');
        if ($password === '' && $this->input->isInteractive()) {
            $password = (string) $this->secret('测试客户密码');
        }
        try {
            $result = $seeder->run($password);
        } catch (LogicException $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info($result['already_seeded'] ? '测试数据已存在，保留当前内容。' : '测试数据已创建。');
            $this->table(['客户 ID', '邮箱'], collect($result['data']['clients'])->map(
                static fn (array $client): array => [$client['id'], $client['email']],
            )->all());
        }
        return self::SUCCESS;
    }
}
