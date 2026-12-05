<?php

namespace Tests\Feature;

use App\Services\Database\UpgradeSnapshot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class UpgradeSnapshotTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->root = sys_get_temp_dir().'/zjmf-upgrade-snapshot-'.bin2hex(random_bytes(10));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->root));
        Schema::create('source_rows', static function (Blueprint $table): void {
            $table->increments('id');
            $table->text('value');
            $table->decimal('amount', 12, 2);
            $table->binary('payload')->nullable();
            $table->index('amount');
        });
        DB::table('source_rows')->insert([
            ['id' => 1, 'value' => "原文 \"引号\" \\ 路径\n😀", 'amount' => '12.34', 'payload' => "\0\xff\"\\"],
            ['id' => 2, 'value' => '', 'amount' => '-0.10', 'payload' => null],
        ]);
    }

    public function test_private_snapshot_restores_the_same_database_and_removes_only_new_tables(): void
    {
        $before = $this->databaseState();
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        $this->assertSame(0700, fileperms($snapshot['directory']) & 0777);
        foreach (['sql', 'manifest'] as $kind) {
            $this->assertSame(0600, fileperms($snapshot[$kind]) & 0777);
        }
        $manifest = json_decode(file_get_contents($snapshot['manifest']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(UpgradeSnapshot::VERSION, $manifest['version']);
        $this->assertSame(DB::connection()->getDatabaseName(), $manifest['target']['database']);
        $this->assertSame(['source_rows'], $manifest['tables']);
        $this->assertSame(hash_file('sha256', $snapshot['sql']), $snapshot['sha256']);
        $this->assertStringNotContainsString((string) DB::connection()->getConfig('password'), file_get_contents($snapshot['manifest']));
        $this->assertSame(['database.sql', 'manifest.json'], $this->snapshotFiles($snapshot['directory']));

        Schema::table('source_rows', static fn (Blueprint $table) => $table->integer('upgraded')->default(1));
        DB::table('source_rows')->where('id', 1)->update(['amount' => '999.99', 'value' => 'Changed']);
        Schema::create('upgrade_added', static fn (Blueprint $table) => $table->increments('id'));
        DB::table('upgrade_added')->insert(['id' => 1]);

        $neighbor = 'zjmf_test_'.bin2hex(random_bytes(12));
        $pdo = DB::connection()->getPdo();
        $pdo->exec('CREATE DATABASE `'.$neighbor.'`');
        try {
            $pdo->exec('CREATE TABLE `'.$neighbor.'`.`upgrade_added` (`id` int PRIMARY KEY)');
            $pdo->exec('INSERT INTO `'.$neighbor.'`.`upgrade_added` VALUES (17)');
            app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
            $this->assertSame($before, $this->databaseState());
            $this->assertSame('12.34', DB::table('source_rows')->where('id', 1)->value('amount'));
            $this->assertFalse(Schema::hasTable('upgrade_added'));
            $this->assertSame(17, (int) $pdo->query('SELECT id FROM `'.$neighbor.'`.`upgrade_added`')->fetchColumn());
        } finally {
            $pdo->exec('DROP DATABASE `'.$neighbor.'`');
        }
        $this->assertSame(['database.sql', 'manifest.json'], $this->snapshotFiles($snapshot['directory']));
        app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
        $this->assertSame($before, $this->databaseState());
    }

    public function test_checksum_failure_refuses_recovery_before_any_database_write(): void
    {
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        DB::table('source_rows')->update(['value' => 'After backup']);
        $before = $this->databaseState();
        file_put_contents($snapshot['sql'], "\n-- corrupt\n", FILE_APPEND);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
            $this->fail('A mismatched checksum must refuse recovery.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('checksum', $error->getMessage());
        }
        $this->assertNoWrites(DB::getQueryLog());
        $this->assertSame($before, $this->databaseState());
        $this->assertSame(['database.sql', 'manifest.json'], $this->snapshotFiles($snapshot['directory']));
    }

    public function test_production_table_prefix_is_preserved_during_same_database_recovery(): void
    {
        Schema::rename('source_rows', 'shd_source_rows');
        DB::connection()->setTablePrefix('shd_');
        $before = $this->databaseState();
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        $manifest = json_decode(file_get_contents($snapshot['manifest']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('shd_', $manifest['target']['prefix']);
        $this->assertSame(['shd_source_rows'], $manifest['tables']);
        Schema::create('upgrade_added', static fn (Blueprint $table) => $table->increments('id'));
        DB::table('source_rows')->update(['amount' => '99.99']);
        app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
        $this->assertSame($before, $this->databaseState());
        $this->assertSame('shd_', DB::connection()->getTablePrefix());
        $this->assertFalse(Schema::hasTable('upgrade_added'));
    }

    public function test_every_target_component_and_unsafe_sql_path_are_checked_before_database_writes(): void
    {
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        $original = json_decode(file_get_contents($snapshot['manifest']), true, flags: JSON_THROW_ON_ERROR);
        $before = $this->databaseState();
        $changes = [
            ['host', 'another-host'], ['port', 1], ['socket', '/tmp/another.sock'],
            ['database', 'zjmf_test_wrong_target'], ['prefix', 'wrong_'],
        ];
        foreach ($changes as [$field, $value]) {
            $changed = $original;
            $changed['target'][$field] = $value;
            $this->writeManifest($snapshot['manifest'], $changed);
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
                $this->fail('A different '.$field.' must refuse recovery.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('target', $error->getMessage());
            }
            $this->assertNoWrites(DB::getQueryLog());
            $this->assertSame($before, $this->databaseState());
        }
        $changed = $original;
        $changed['sqlfile'] = '../outside.sql';
        $this->writeManifest($snapshot['manifest'], $changed);
        try {
            app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
            $this->fail('A relative SQL path must refuse recovery.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('target', $error->getMessage());
        }
        $this->assertSame($before, $this->databaseState());
    }

    public function test_visible_views_and_triggers_are_restored_with_their_original_behavior(): void
    {
        Schema::create('audit_rows', static function (Blueprint $table): void {
            $table->increments('id');
            $table->text('note');
        });
        DB::unprepared('CREATE TRIGGER source_audit AFTER INSERT ON source_rows FOR EACH ROW INSERT INTO audit_rows(note) VALUES (NEW.value)');
        DB::unprepared('CREATE VIEW source_view AS SELECT id,value,amount FROM source_rows WHERE id=1');
        $before = $this->databaseState();
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        $manifest = json_decode(file_get_contents($snapshot['manifest']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['source_view'], $manifest['views']);
        $this->assertSame(['source_audit'], $manifest['triggers']);
        DB::unprepared('DROP TRIGGER source_audit');
        DB::unprepared('CREATE TRIGGER source_audit AFTER INSERT ON source_rows FOR EACH ROW INSERT INTO audit_rows(note) VALUES (UPPER(NEW.value))');
        DB::unprepared('CREATE OR REPLACE VIEW source_view AS SELECT id,value,amount FROM source_rows WHERE id>99');
        Schema::create('upgrade_added', static fn (Blueprint $table) => $table->increments('id'));
        DB::unprepared('CREATE VIEW upgrade_view AS SELECT id FROM upgrade_added');
        DB::table('source_rows')->insert(['value' => 'modified', 'amount' => '1.00']);
        app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
        $this->assertSame($before, $this->databaseState());
        $this->assertSame(1, DB::table('source_view')->value('id'));
        $this->assertSame(0, DB::table('audit_rows')->count());
        DB::table('source_rows')->insert(['value' => 'mixedCase', 'amount' => '0.01']);
        $this->assertSame('mixedCase', DB::table('audit_rows')->value('note'));
        $this->assertSame(['database.sql', 'manifest.json'], $this->snapshotFiles($snapshot['directory']));
    }

    public function test_visible_event_is_included_and_restored_without_enabling_its_execution(): void
    {
        DB::unprepared("CREATE EVENT snapshot_event ON SCHEDULE AT '2035-01-01 00:00:00' DISABLE DO SELECT 1");
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        $manifest = json_decode(file_get_contents($snapshot['manifest']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['snapshot_event'], $manifest['events']);
        DB::unprepared('DROP EVENT snapshot_event');
        DB::unprepared("CREATE EVENT upgrade_event ON SCHEDULE AT '2035-01-01 00:00:00' DISABLE DO SELECT 2");
        app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
        $events = DB::select('SELECT EVENT_NAME AS name,STATUS AS state FROM information_schema.EVENTS WHERE EVENT_SCHEMA=? ORDER BY EVENT_NAME', [DB::connection()->getDatabaseName()]);
        $this->assertSame([['name' => 'snapshot_event', 'state' => 'DISABLED']], array_map(static fn ($row) => (array) $row, $events));
    }

    public function test_visible_routines_are_never_silently_omitted_when_dump_privileges_are_missing(): void
    {
        DB::unprepared('CREATE PROCEDURE snapshot_procedure() SELECT 7');
        $before = $this->databaseState();
        try {
            $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        } catch (RuntimeException $error) {
            // MySQL 5.7 needs mysql.proc privileges in addition to this database's grants.
            $this->assertStringContainsString('Database snapshot failed', $error->getMessage());
            $this->assertMatchesRegularExpression('/(?:denied|mysql\.proc)/i', $error->getMessage());
            $this->assertSame($before, $this->databaseState());
            foreach (File::directories($this->root) as $directory) {
                $this->assertSame([], $this->snapshotFiles($directory));
            }
            return;
        }
        $manifest = json_decode(file_get_contents($snapshot['manifest']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([['name' => 'snapshot_procedure', 'type' => 'PROCEDURE']], $manifest['routines']);
        DB::unprepared('DROP PROCEDURE snapshot_procedure');
        app(UpgradeSnapshot::class)->restore($snapshot['manifest']);
        $this->assertSame(7, (int) DB::select('CALL snapshot_procedure()')[0]->{'7'});
    }

    public function test_dump_failure_removes_partial_sql_and_credentials_without_touching_source_data(): void
    {
        $before = $this->databaseState();
        try {
            app(UpgradeSnapshot::class)->create($this->root, dumpBinary: '/bin/false');
            $this->fail('A failed dump must not produce a usable snapshot.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Database snapshot failed', $error->getMessage());
        }
        $this->assertSame($before, $this->databaseState());
        foreach (File::directories($this->root) as $directory) {
            $this->assertSame([], $this->snapshotFiles($directory));
        }
    }

    public function test_snapshot_root_cannot_use_the_public_disk_even_without_a_web_symlink(): void
    {
        $publicDisk = $this->root.'/future-public-disk';
        config(['filesystems.disks.public.root' => $publicDisk]);
        $before = $this->databaseState();
        foreach ([$publicDisk, $publicDisk.'/backups'] as $root) {
            try {
                app(UpgradeSnapshot::class)->create($root);
                $this->fail('A public disk directory must not contain a database snapshot.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('public', $error->getMessage());
            }
        }
        $this->assertSame([], File::allFiles($this->root));
        $this->assertSame($before, $this->databaseState());
    }

    public function test_restore_process_failure_keeps_the_recovery_files_and_removes_temporary_credentials(): void
    {
        $snapshot = app(UpgradeSnapshot::class)->create($this->root);
        DB::table('source_rows')->update(['value' => 'Still needs recovery']);
        $before = $this->databaseState();
        try {
            app(UpgradeSnapshot::class)->restore($snapshot['manifest'], '/bin/false');
            $this->fail('A failed restore process must not report success.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('recovery failed', $error->getMessage());
        }
        $this->assertSame($before, $this->databaseState());
        $this->assertSame($snapshot['sha256'], hash_file('sha256', $snapshot['sql']));
        $this->assertSame(['database.sql', 'manifest.json'], $this->snapshotFiles($snapshot['directory']));
    }

    private function databaseState(): array
    {
        $pdo = DB::connection()->getPdo();
        $objects = $pdo->query('SHOW FULL TABLES')->fetchAll(\PDO::FETCH_NUM);
        $state = [];
        foreach ($objects as [$table, $type]) {
            $quoted = '`'.str_replace('`', '``', $table).'`';
            if ($type === 'BASE TABLE') {
                $state[$table] = ['create' => $pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(\PDO::FETCH_NUM)[1],
                    'rows' => $pdo->query('SELECT * FROM '.$quoted.' ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC)];
            }
        }
        ksort($state);
        return $state;
    }

    private function snapshotFiles(string $directory): array
    {
        $names = [];
        foreach (new \FilesystemIterator($directory) as $file) {
            $names[] = $file->getFilename();
        }
        sort($names);
        return $names;
    }

    private function writeManifest(string $path, array $manifest): void
    {
        file_put_contents($path, json_encode($manifest, JSON_THROW_ON_ERROR));
    }

    private function assertNoWrites(array $queries): void
    {
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(?:insert|update|delete|replace|drop|alter|create|truncate)\b/i', $query['query']);
        }
    }
}
