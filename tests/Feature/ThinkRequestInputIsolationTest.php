<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class ThinkRequestInputIsolationTest extends TestCase
{
    public static function methods(): array
    {
        return ['GET' => ['GET', false], 'JSON GET' => ['GET', true], 'form POST' => ['POST', false], 'JSON POST' => ['POST', true]];
    }

    #[DataProvider('methods')]
    public function test_input_overrides_preserve_identity_and_do_not_change_the_original_request(string $method, bool $json): void
    {
        $input = ['hid' => '10', 'uid' => '88', 'contactid' => '99'];
        $original = $json
            ? Request::create('/service', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($input))
            : Request::create('/service', $method, $input);
        $original->attributes->add(['uid' => 7, 'contactid' => 4]);
        $this->app->instance('request', $original);

        $legacy = new ThinkRequest();
        $host = $legacy->withInput(['hid' => 20, 'uid' => 89, 'contactid' => 100]);
        $this->assertSame(20, $host->param('hid/d'));
        $this->assertSame(7, $host->uid);
        $this->assertSame(4, $host->contactid);
        $this->assertSame($method, $host->method());
        if ($method === 'GET') {
            $this->assertSame(20, $host->get('hid/d'));
            $this->assertSame($json ? [] : $input, $original->query());
        }
        $this->assertSame($input, $original->input());
        $host->order = 'id';
        $this->assertNull($legacy->param('order'));

        $next = Request::create('/service', 'GET', ['hid' => '30']);
        $next->attributes->set('uid', 12);
        $this->app->instance('request', $next);
        $this->assertSame(12, $legacy->uid);
        $this->assertSame(30, $legacy->param('hid/d'));
        $this->assertSame(7, $host->uid);
        $this->assertSame(20, $host->param('hid/d'));
    }
}
