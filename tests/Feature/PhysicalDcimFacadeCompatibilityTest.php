<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use Tests\TestCase;

final class PhysicalDcimFacadeCompatibilityTest extends TestCase
{
    public function test_initialization_retains_the_original_fluent_instance_and_access_settings_override(): void
    {
        $driver = new class extends Dcim {
            public array $accessSettings = [];
            public function formatAccesshash($accesshash)
            {
                $this->accessSettings[] = $accesshash;
                $this->user_prefix = 'overridden-customer-';
                return $this->user_prefix;
            }
        };

        $result = $driver->init([
            'secure' => 1, 'hostname' => 'synthetic.example.invalid', 'port' => '8443',
            'username' => 'synthetic-user', 'password' => '', 'accesshash' => 'prefix:legacy-value',
        ]);

        $this->assertSame($driver, $result);
        $this->assertSame('https://synthetic.example.invalid:8443', $driver->url);
        $this->assertSame('synthetic-user', $driver->username);
        $this->assertFalse($driver->error);
        $this->assertSame(['prefix:legacy-value'], $driver->accessSettings);
        $this->assertSame('overridden-customer-', $driver->user_prefix);
        $this->assertSame($driver, $driver->init());
        $this->assertTrue($driver->error);
        $this->assertCount(1, $driver->accessSettings);
    }

    public function test_catalogue_reuses_the_overridable_transport_and_updates_the_original_connection_error(): void
    {
        $driver = new class extends Dcim {
            public array $requests = [];
            public function post($action, $data = [], $timeout = 30)
            {
                $this->requests[] = [$action, $data, $timeout, $this->url];
                return $action === 'getHouse'
                    ? ['status' => 'error', 'msg' => 'Synthetic unavailable connection']
                    : ['status' => 'success', 'data' => ['original-transport']];
            }
        };
        $driver->url = 'https://first.example.invalid';

        $this->assertFalse($driver->testLink());
        $this->assertSame('Synthetic unavailable connection', $driver->link_error_msg);
        $driver->url = 'https://second.example.invalid';
        $this->assertSame(['status' => 'success', 'data' => ['original-transport']], $driver->getArea());
        $this->assertSame([
            ['getHouse', [], 5, 'https://first.example.invalid'],
            ['getArea', [], 10, 'https://second.example.invalid'],
        ], $driver->requests);
    }
}
