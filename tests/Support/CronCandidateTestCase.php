<?php

namespace Tests\Support;

use App\Services\Cron\CronTaskContext;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\HostSyncSignature;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOStatement;
use Tests\TestCase;

final class CronCandidateEffects
{
    public static array $counts = [];

    public static array $trace = [];

    public static $onHttp = null;

    public static $onResource = null;

    public static $onSuspend = null;

    public static $onEmail = null;

    public static bool $functional = false;

    public static array $async = [];

    public static bool $authorized = false;

    public static bool $countOnlyAsync = false;

    public static int $asyncRows = 0;

    public static int $maxAsyncBatch = 0;

    public static $onAsync = null;

    public static $onCertify = null;

    public static int $latencyUs = 0;

    public static float $supplierMs = 0;

    public static function wait(): void
    {
        $start = hrtime(true);
        if (self::$latencyUs) {
            usleep(self::$latencyUs);
        }
        self::$supplierMs += (hrtime(true) - $start) / 1e6;
    }

    public static function hit(string $name, $id = null): void
    {
        self::$counts[$name] = (self::$counts[$name] ?? 0) + 1;
        if (self::$functional && $id !== null) {
            self::$trace[] = [$name, $id];
        }
    }

    public static function resource(...$args): array
    {
        self::hit('resource_calls', $args[2]['host_id']);
        self::wait();

        return self::$onResource ? (self::$onResource)(...$args) : ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Pending']]];
    }
}
final class CronCandidateHttp
{
    public function downstreamRequest($url, $data): array
    {
        CronCandidateEffects::hit('retry_http_calls', $data['id']);
        CronCandidateEffects::wait();

        return CronCandidateEffects::$onHttp ? (CronCandidateEffects::$onHttp)($url, $data) : ['status' => 200];
    }
}
final class CronCandidateHost
{
    public bool $is_admin = false;

    public function suspend($id, ...$args): array
    {
        CronCandidateEffects::hit('suspend_calls', $id);
        if (CronCandidateEffects::$onSuspend) {
            (CronCandidateEffects::$onSuspend)($id);
        }
        DB::table('host')->where('id', $id)->update(['domainstatus' => 'Suspended']);

        return ['status' => 200];
    }
}
final class CronCandidateMap
{
    public function saveMap(...$args): void
    {
        CronCandidateEffects::hit('map_writes');
    }

    public function cronSuccess(...$args): void
    {
        CronCandidateEffects::hit('cron_success');
    }
}
final class CronCandidateHostModel
{
    public function isZjmfApi($id): bool
    {
        CronCandidateEffects::hit('is_api_checks');

        return false;
    }
}
final class CronCandidateEmail
{
    public function sendEmailBase(...$args): bool
    {
        CronCandidateEffects::hit('email_calls', $args[0]);
        if (CronCandidateEffects::$onEmail) {
            (CronCandidateEffects::$onEmail)(...$args);
        }

return true;
    }
}
final class CronCandidateSms {}

final class CronCandidateMeter
{
    public static bool $active = false;

    public static array $queries = [];

    public static array $fetched = [];

    public static float $payloadMeterMs = 0;

    public static function label(string $sql): string
    {
        if (str_starts_with($sql, 'select') && str_contains($sql, 'from `shd_zjmf_pushhost`')) {
            return 'retry_candidates';
        }
        if (str_starts_with($sql, 'update `shd_zjmf_pushhost`')) {
            return str_contains($sql, '`time` =') ? 'retry_claim' : 'retry_acknowledgement';
        }
        if (str_contains($sql, 'from `shd_host` where `domainstatus`')) {
            return 'certification_candidates';
        }
        if (str_starts_with($sql, 'select `a`.`id`, `a`.`productid`, `a`.`dcimid`')) {
            return 'pending_candidates';
        }
        if (str_starts_with($sql, 'select `stream_info` from `shd_host`')) {
            return 'retry_current_binding';
        }
        if (str_starts_with($sql, 'select * from `shd_host` where `id`')) {
            return 'pending_current_binding';
        }
        if (str_starts_with($sql, 'select * from `shd_products`')) {
            return 'pending_current_product';
        }
        if (str_starts_with($sql, 'select `uid`, `productid`, `domain`, `billingcycle`, `regdate`')) {
            return 'post_suspend_notification_recheck';
        }
        if (str_starts_with($sql, 'select')) {
            return 'other_select';
        }

        return strtok($sql, ' ').'_other';
    }

    public static function rowBytes(array $rows): int
    {
        $bytes = 0;
        foreach ($rows as $row) {
            foreach ($row as $value) {
                if ($value !== null) {
                    $bytes += strlen((string) $value);
                }
            }
        }

        return $bytes;
    }

    public static function reset(): void
    {
        self::$queries = [];
        self::$fetched = [];
        self::$payloadMeterMs = 0;
    }

    public static function add(string $label, string $key, float|int $value): void
    {
        self::$queries[$label][$key] = (self::$queries[$label][$key] ?? 0) + $value;
    }
}
final class CronCandidateStatement extends PDOStatement
{
    public function execute(?array $params = null): bool
    {
        $start = hrtime(true);
        try {
            return parent::execute($params);
        } finally {
            if (CronCandidateMeter::$active) {
                CronCandidateMeter::add(CronCandidateMeter::label($this->queryString), 'pdo_execute_ms', (hrtime(true) - $start) / 1e6);
            }
        }
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $start = hrtime(true);
        $rows = parent::fetchAll($mode, ...$args);
        $this->record($rows, (hrtime(true) - $start) / 1e6);

        return $rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed
    {
        $start = hrtime(true);
        $row = parent::fetch($mode, $orientation, $offset);
        if ($row !== false) {
            $this->record([(array) $row], (hrtime(true) - $start) / 1e6);
        }

        return $row;
    }

    private function record(array $rows, float $ms): void
    {
        if (! CronCandidateMeter::$active) {
            return;
        }
        $label = CronCandidateMeter::label($this->queryString);
        $meter = hrtime(true);
        $bytes = CronCandidateMeter::rowBytes($rows);
        CronCandidateMeter::$payloadMeterMs += (hrtime(true) - $meter) / 1e6;
        $stats = CronCandidateMeter::$fetched[$label] ?? ['fetch_calls' => 0, 'rows' => 0, 'value_bytes' => 0, 'fetch_ms' => 0];
        $stats['fetch_calls']++;
        $stats['rows'] += count($rows);
        $stats['value_bytes'] += $bytes;
        $stats['fetch_ms'] += $ms;
        CronCandidateMeter::$fetched[$label] = $stats;
    }
}

abstract class CronCandidateTestCase extends TestCase
{
    use ProductEditDatabase;

    protected const CLOCK = 1796529600;

    protected PDO $pdo;

    protected function setUp(): void
    {
        // Install legacy doubles only inside the isolated test process, before Laravel registers its aliases.
        require_once __DIR__.'/../Fixtures/cron_candidate_effects.php';
        foreach ([
            'app\\common\\logic\\Host' => CronCandidateHost::class,
            'app\\common\\logic\\RunMap' => CronCandidateMap::class,
            'app\\common\\logic\\Email' => CronCandidateEmail::class,
            'app\\common\\logic\\Sms' => CronCandidateSms::class,
            'app\\common\\model\\HostModel' => CronCandidateHostModel::class,
        ] as $legacy => $double) {
            class_alias($double, $legacy);
        }
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['host', 'products', 'zjmf_pushhost']);
        (require base_path('database/migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        foreach (['userid (uid)', 'productid (productid)', 'serverid (serverid)', 'domainstatus (domainstatus)', 'idx_host_nextduedate_id (nextduedate,id)'] as $index) {
            DB::statement('ALTER TABLE shd_host ADD KEY '.$index);
        }
        foreach (['ststus (status)', 'host_id (host_id)', 'num (num)'] as $index) {
            DB::statement('ALTER TABLE shd_zjmf_pushhost ADD KEY '.$index);
        }
        DB::table('products')->insert(['id' => 1, 'name' => 'Synthetic resource product', 'api_type' => 'resource', 'type' => 'other', 'zjmf_api_id' => 1, 'resource_pid' => 91]);
        $GLOBALS['cron_closure_clock'] = self::CLOCK;
        $GLOBALS['cron_closure_certified'] = true;
        $this->travelTo(Carbon::createFromTimestamp(self::CLOCK));
        $this->app->instance(LegacyHttpClient::class, new CronCandidateHttp);
        $this->app->instance('cron.candidate.request', new \stdClass);
        $this->pdo = DB::connection()->getPdo();
        $this->pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [CronCandidateStatement::class]);
        DB::listen(static function (QueryExecuted $event): void {
            if (! CronCandidateMeter::$active) {
                return;
            }
            $label = CronCandidateMeter::label($event->sql);
            CronCandidateMeter::add($label, 'count', 1);
            CronCandidateMeter::add($label, 'query_event_ms', $event->time);
            CronCandidateMeter::$queries[$label]['sample_sql'] = $event->sql;
            CronCandidateMeter::$queries[$label]['sample_bindings'] = $event->bindings;
        });
        // Warm only schema metadata, outside timed action. No candidate rows or driver calls.
        HostUpstreamBinding::where(ThinkDbBridge::name('host')->alias('a')->leftJoin('products b', 'a.productid=b.id'), 'a', 'b', 'api_type', 'resource');
    }

    protected function populateFixture(int $size, string $path): void
    {
        $hosts = [];
        $pushes = [];
        for ($id = 1; $id <= $size; $id++) {
            $hosts[] = $this->hostData($id, $path === 'inventory' ? 'Pending' : 'Active');
            if ($path === 'inventory') {
                $pushes[] = $this->pushData($id);
            }
            if (count($hosts) === 200 || $id === $size) {
                DB::table('host')->insert($hosts);
                $hosts = [];
                if ($pushes !== []) {
                    DB::table('zjmf_pushhost')->insert($pushes);
                    $pushes = [];
                }
            }
        }
    }

    protected function hostData(int $id, string $status): array
    {
        return ['id' => $id, 'uid' => 1 + ($id % 100), 'productid' => 1, 'dcimid' => $id, 'domainstatus' => $status, 'regdate' => self::CLOCK - 864000, 'nextduedate' => self::CLOCK + 864000,
            'domain' => 'host-'.$id.'.synthetic.invalid', 'notes' => str_repeat('n', 1024), 'assignedips' => str_repeat('192.0.2.17,', 16), 'suspendreason' => str_repeat('s', 128),
            'billingcycle' => 'monthly', 'password' => str_repeat('p', 64), 'stream_info' => json_encode(['downstream_url' => 'https://callback.invalid', 'downstream_token' => 'synthetic-token', 'downstream_id' => $id]),
            'binding_api_type' => 'resource', 'binding_zjmf_api_id' => 1, 'binding_resource_pid' => 91, 'binding_product_type' => 'other'];
    }

    protected function pushData(int $id): array
    {
        return ['id' => $id, 'host_id' => $id, 'num' => 0, 'status' => 0, 'url' => 'https://callback.invalid/api/host/sync', 'post_data' => json_encode(HostSyncSignature::sign([
            'id' => $id, 'domain' => 'host-'.$id.'.synthetic.invalid', 'domainstatus' => 'Active', 'password' => str_repeat('p', 64), 'assignedips' => str_repeat('192.0.2.17,', 16)], 'synthetic-token'))];
    }

    protected function hostRow(int $id, string $status): void
    {
        DB::table('host')->insert($this->hostData($id, $status));
    }

    protected function pushRow(int $id): void
    {
        DB::table('zjmf_pushhost')->insert($this->pushData($id));
    }

    protected function sessionCounters(): array
    {
        $rows = $this->pdo->query("SHOW SESSION STATUS WHERE Variable_name LIKE 'Handler_read%' OR Variable_name IN ('Bytes_sent','Bytes_received','Rows_sent','Rows_examined','Created_tmp_tables','Created_tmp_disk_tables')")->fetchAll(PDO::FETCH_KEY_PAIR);

        return array_map('intval', $rows);
    }

    protected function delta(array $a, array $b): array
    {
        $delta = [];
        foreach ($b as $key => $value) {
            $delta[$key] = $value - ($a[$key] ?? 0);
        }

return $delta;
    }

    protected function context(): CronTaskContext
    {
        return new CronTaskContext(static fn (...$args) => CronCandidateEffects::hit('audit_calls'));
    }

    protected function resetEffects(): void
    {
        CronCandidateEffects::$counts = [];
        CronCandidateEffects::$trace = [];
        CronCandidateEffects::$functional = false;
        CronCandidateEffects::$async = [];
        CronCandidateEffects::$asyncRows = 0;
        CronCandidateEffects::$maxAsyncBatch = 0;
        CronCandidateEffects::$onHttp = null;
        CronCandidateEffects::$onResource = null;
        CronCandidateEffects::$onSuspend = null;
        CronCandidateEffects::$onEmail = null;
        CronCandidateEffects::$onAsync = null;
        CronCandidateEffects::$onCertify = null;
        CronCandidateEffects::$authorized = false;
        CronCandidateEffects::$countOnlyAsync = false;
        CronCandidateEffects::$latencyUs = 0;
        CronCandidateEffects::$supplierMs = 0;
    }
}
