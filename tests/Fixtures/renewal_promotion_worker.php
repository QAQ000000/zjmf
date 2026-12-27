<?php

use App\Services\Logic\Renew;
use App\Services\Renewals\RenewalPromotion;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

[$database, $uid, $hid] = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (getenv('ZJMF_TEST_MYSQL') !== '1' || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== (getenv('ZJMF_TEST_MYSQL_PORT') ?: '15357')
    || ! preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $database)) {
    throw new RuntimeException('Expected isolated MySQL test database.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.prefix' => 'shd_', 'database.connections.mysql.strict' => false]);
DB::purge('mysql');
Http::preventStrayRequests();
request()->attributes->set('uid', $uid);
$input = ['renew_promo' => 'AGAIN'];
$line = (array) DB::table('host')->find($hid);
$input['renew_quote'] = RenewalPromotion::fromInput($input)->preview($uid, ['hosts' => [$line], 'total' => '10.00'])['renew_quote'];
echo DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
flush();
$result = (new Renew)->renew($hid, 'monthly', RenewalPromotion::fromInput($input));
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
