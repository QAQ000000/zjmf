<?php

namespace App\Console\Commands;

use App\Services\Logic\LegacyLoginUpdates;
use App\Support\ThinkDbBridge;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ZjmfInstallCommand extends Command
{
    protected $signature = 'zjmf:install
        {--admin=admin : Super administrator login username}
        {--password= : Super administrator login password}
        {--email=admin@example.com : Super administrator email}
        {--site-name=ZJMF Cloud : Site / company name}
        {--domain= : Site URL (defaults to APP_URL)}
        {--skip-migrate : Skip running Laravel incremental migrations}
        {--force : Allow re-initializing admin/site metadata when install.lock exists}';

    protected $description = 'Initialize an empty ZJMF database from the legacy baseline schema, run Laravel migrations, and create the super administrator';

    public function handle(LegacyLoginUpdates $updates): int
    {
        $lockFile = base_path('data/install.lock');
        $force = (bool) $this->option('force');
        if (file_exists($lockFile) && !$force) {
            $this->error('System is already installed (data/install.lock exists). Pass --force only if you intend to update admin/site metadata.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? '');
        if ($password === '') {
            if ($this->input->isInteractive()) {
                $password = (string) $this->secret('Enter super administrator password');
            }
            if ($password === '') {
                $this->error('Missing super administrator password. Provide --password=... when running non-interactively.');

                return self::FAILURE;
            }
        }

        $connection = DB::connection();
        if (!$this->importBaselineSchemaIfEmpty($connection)) {
            return self::FAILURE;
        }

        if (!$this->option('skip-migrate')) {
            $migrateStatus = Artisan::call('migrate', ['--force' => true], $this->output);
            if ($migrateStatus !== self::SUCCESS) {
                return self::FAILURE;
            }
        }
        app(\App\Services\Catalog\CatalogPublicationSchema::class)->ensure();
        app(\App\Services\Bots\BotSchema::class)->ensure();

        $adminLogin = trim((string) $this->option('admin')) ?: 'admin';
        $adminEmail = trim((string) $this->option('email')) ?: 'admin@example.com';
        $siteName = trim((string) $this->option('site-name')) ?: 'ZJMF Cloud';
        $domain = rtrim(trim((string) ($this->option('domain') ?: config('app.url', ''))), '/');
        $adminPrefix = trim((string) config('zjmf.admin_prefix', 'admin'), '/') ?: 'admin';

        DB::transaction(function () use ($adminLogin, $password, $adminEmail, $siteName, $domain, $adminPrefix, $updates): void {
            $now = time();
            $roleId = $this->ensureSuperAdminRole($now);
            $adminId = $this->ensureSuperAdminUser($adminLogin, $password, $adminEmail, $now);
            $this->ensureAdminAssignments($adminId, $roleId);
            $this->saveSiteConfiguration($siteName, $domain, $adminPrefix);
            if (configuration('system_install_last')) {
                $updates->apply();
            }
        });

        $dataDir = dirname($lockFile);
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0755, true);
        }
        file_put_contents($lockFile, json_encode([
            'installed_at' => date('c'),
            'admin' => $adminLogin,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

        $this->info("ZJMF initialized. Admin user '{$adminLogin}' is ready at /{$adminPrefix}.");

        return self::SUCCESS;
    }

    private function importBaselineSchemaIfEmpty(Connection $connection): bool
    {
        if (Schema::hasTable('configuration') && Schema::hasTable('user')) {
            $this->line('Core ZJMF tables already exist; skipping baseline SQL import.');

            return true;
        }

        $prefix = $connection->getTablePrefix();
        $schema = $connection->getSchemaBuilder();
        foreach ($schema->getTableListing($schema->getCurrentSchemaName(), schemaQualified: false) as $table) {
            if (str_starts_with(strtolower($table), strtolower($prefix))) {
                $this->error("Refusing to import baseline SQL: table '{$table}' already exists, but core ZJMF tables are missing. Restore the missing tables or use an empty target.");

                return false;
            }
        }

        if ($connection->getDriverName() !== 'mysql') {
            $this->error('Baseline SQL import requires a MySQL connection when core tables are missing.');

            return false;
        }

        $schemaPath = database_path('legacy/mysql-schema.sql');
        if (!is_file($schemaPath)) {
            $this->error("Baseline SQL file not found: {$schemaPath}");

            return false;
        }

        $sql = file_get_contents($schemaPath);
        if ($sql === false || $sql === '') {
            $this->error("Failed to read baseline SQL file: {$schemaPath}");

            return false;
        }

        if ($prefix !== 'shd_') {
            $sql = str_replace('`shd_', "`{$prefix}", $sql);
            // Some legacy statements name their target table without backticks.
            $sql = preg_replace_callback(
                '/^((?:ALTER TABLE|UPDATE|INSERT INTO|DELETE FROM)\h+)shd_([a-z0-9_]+)\b/im',
                static fn (array $match) => $match[1] . "`{$prefix}{$match[2]}`",
                $sql
            );
        }

        $this->info('Importing baseline ZJMF schema into empty MySQL database...');
        $connection->unprepared($sql);

        return true;
    }

    private function ensureSuperAdminRole(int $now): int
    {
        $authIds = ThinkDbBridge::name('auth_rule')->column('id') ?: [];
        $authRole = implode(',', array_map('intval', $authIds));
        $existingRole = ThinkDbBridge::name('role')->where('id', 1)->find();
        if ($existingRole) {
            ThinkDbBridge::name('role')->where('id', 1)->update([
                'status' => 1,
                'update_time' => $now,
                'auth_role' => $authRole,
            ]);

            return 1;
        }

        ThinkDbBridge::name('role')->insert([
            'id' => 1,
            'parent_id' => 0,
            'status' => 1,
            'create_time' => $now,
            'update_time' => $now,
            'list_order' => 0,
            'name' => '超级管理员',
            'remark' => '拥有网站最高管理员权限！',
            'auth_role' => $authRole,
        ]);

        return 1;
    }

    private function ensureSuperAdminUser(string $login, string $password, string $email, int $now): int
    {
        $payload = [
            'user_login' => $login,
            'user_pass' => cmf_password($password),
            'user_email' => $email,
            'user_nickname' => $login,
            'user_type' => 1,
            'user_status' => 1,
            'language' => 'CN',
        ];

        $existing = ThinkDbBridge::name('user')->where('user_login', $login)->find();
        if ($existing) {
            ThinkDbBridge::name('user')->where('id', $existing['id'])->update($payload);

            return (int) $existing['id'];
        }

        $firstAdmin = ThinkDbBridge::name('user')->where('id', 1)->find();
        if ($firstAdmin) {
            ThinkDbBridge::name('user')->where('id', 1)->update($payload);

            return 1;
        }

        return (int) ThinkDbBridge::name('user')->insertGetId($payload + ['id' => 1, 'create_time' => $now]);
    }

    private function ensureAdminAssignments(int $adminId, int $roleId): void
    {
        $hasRole = ThinkDbBridge::name('role_user')
            ->where('user_id', $adminId)
            ->where('role_id', $roleId)
            ->find();
        if (!$hasRole) {
            ThinkDbBridge::name('role_user')->insert(['role_id' => $roleId, 'user_id' => $adminId]);
        }

        if (Schema::hasTable('ticket_department_admin')) {
            foreach ([1, 2, 3] as $deptId) {
                $exists = ThinkDbBridge::name('ticket_department_admin')
                    ->where('admin_id', $adminId)
                    ->where('dptid', $deptId)
                    ->find();
                if (!$exists) {
                    ThinkDbBridge::name('ticket_department_admin')->insert([
                        'admin_id' => $adminId,
                        'dptid' => $deptId,
                    ]);
                }
            }
        }
    }

    private function saveSiteConfiguration(string $siteName, string $domain, string $adminPrefix): void
    {
        updateConfiguration('company_name', $siteName);
        if ($domain !== '') {
            updateConfiguration('domain', $domain);
        }
        updateConfiguration('admin_application', $adminPrefix);

        if (empty(configuration('system_token')) && function_exists('create_system_token')) {
            create_system_token();
        }

        if (cmf_option_table() !== null) {
            cmf_set_option('site_info', [
                'company_name' => $siteName,
                'domain' => $domain,
                'admin_application' => $adminPrefix,
            ]);
        }
    }
}
