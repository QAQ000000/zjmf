<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use \Tests\Support\MySqlTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useIsolatedMySql();
        config(['zjmf.credential_key' => 'base64:'.base64_encode(random_bytes(32))]);
    }
}
