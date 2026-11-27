<?php

namespace App\Services\Logic {
    // Keep log writes inside this isolated fixture process.
    function active_log_final($description, $userid = 0, $type = 0, $typeDataId = 0, $fromType = 1)
    {
        $GLOBALS['synthetic_console_logs'][] = compact('description', 'userid', 'type', 'typeDataId');
    }
}

namespace {
    define('UPLOAD_PATH', $argv[1].'/');
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (config('database.default') !== 'sqlite'
        || config('database.connections.sqlite.database') !== ':memory:'
        || config('cache.default') !== 'array'
        || config('session.driver') !== 'array'
        || config('queue.default') !== 'sync'
        || config('mail.default') !== 'array') {
        throw new \RuntimeException('Console regression requires an isolated environment.');
    }
    \Illuminate\Support\Facades\Schema::create('products', function ($table) {
        $table->integer('id')->primary();
        $table->string('type');
        $table->string('config_option1');
        $table->string('api_type');
        $table->integer('zjmf_api_id');
    });
    \Illuminate\Support\Facades\Schema::create('host', function ($table) {
        $table->integer('id')->primary();
        $table->integer('serverid');
        $table->integer('dcimid');
        $table->integer('uid');
        $table->integer('productid');
    });
    \Illuminate\Support\Facades\DB::table('products')->insert([
        'id' => 7, 'type' => 'dcim', 'config_option1' => 'rent', 'api_type' => '', 'zjmf_api_id' => 0,
    ]);
    \Illuminate\Support\Facades\DB::table('host')->insert([
        'id' => 77, 'serverid' => 1, 'dcimid' => 99, 'uid' => 17, 'productid' => 7,
    ]);

    $console = new class extends \App\Services\Logic\Dcim
    {
        public array $requests = [];
        public bool $syntheticSuccess = true;

        public function setUrl($serverid)
        {
            $this->requests[] = ['server' => $serverid];
            $this->error = false;
        }

        public function post($action, $data = [], $timeout = 30)
        {
            $this->requests[] = ['action' => $action, 'data' => $data];
            return $this->syntheticSuccess
                ? ['status' => 'success', 'url' => 'https://synthetic.invalid/java/console.jnlp']
                : ['status' => 'error', 'msg' => 'Synthetic rejection'];
        }

        public function curl_get($url, $timeout = 30)
        {
            $this->requests[] = ['download' => $url];
            return '<jnlp>Synthetic console</jnlp>';
        }
    };
    $console->syntheticSuccess = $argv[3] === 'success';
    try {
        $result = $console->{$argv[2]}(77);
    } catch (\Throwable $error) {
        fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
        exit(1);
    }
    $result['requests'] = $console->requests;
    $result['logs'] = $GLOBALS['synthetic_console_logs'] ?? [];
    echo json_encode($result, JSON_THROW_ON_ERROR);
}
