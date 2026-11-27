<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;
use think\Request as ThinkRequest;

class LegacyInputHelperCompatibilityTest extends TestCase
{
    public function test_type_modifiers_and_filters_read_the_actual_field(): void
    {
        $this->bindRequest(Request::create('/', 'POST', [
            'uid' => '7', 'amount' => '12.50', 'enabled' => '0',
            'ids' => ['2', '3'], 'zero' => 0, 'text' => ' <test> ',
        ]));

        $this->assertSame(7, input('uid/d'));
        $this->assertSame(12.5, input('amount/f'));
        $this->assertFalse(input('enabled/b'));
        $this->assertSame(['2', '3'], input('ids/a'));
        $this->assertSame([0], input('zero/a'));
        $this->assertSame('0', input('zero/s'));
        $this->assertSame('&lt;test&gt;', input('text', '', 'trim,htmlspecialchars'));
    }

    public function test_missing_typed_values_preserve_defaults_for_partial_updates(): void
    {
        $this->bindRequest(Request::create('/'));

        foreach (['d', 'f', 'b', 'a', 's'] as $type) {
            $this->assertNull(input('missing/'.$type));
            $this->assertSame('', input('missing/'.$type, ''));
            $this->assertSame('fallback', input('missing/'.$type, 'fallback'));
        }
        $this->assertNull((new ThinkRequest())->param('missing/d'));
    }

    public function test_scopes_keep_query_body_json_and_route_values_separate(): void
    {
        $request = Request::create('/?uid=8', 'POST', ['uid' => '7']);
        $route = new Route('POST', '/', fn () => null);
        $route->bind($request);
        $route->setParameter('id', '41');
        $request->setRouteResolver(fn () => $route);
        $this->bindRequest($request);

        $this->assertSame(8, input('get.uid/d'));
        $this->assertSame(7, input('post.uid/d'));
        $this->assertSame(7, input('param.uid/d'));
        $this->assertSame(41, input('id/d'));

        $json = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"uid":"9"}');
        $this->bindRequest($json);
        $this->assertSame(9, input('post.uid/d'));
    }

    public function test_existence_checks_accept_zero_false_and_empty_arrays(): void
    {
        $request = Request::create('/?query_only=0', 'POST', [
            'zero' => '0', 'disabled' => false, 'ids' => [], 'empty' => '',
            'nested' => ['value' => 0], 'null' => null,
        ]);
        $this->bindRequest($request);

        foreach (['zero', 'disabled', 'ids', 'empty', 'nested.value'] as $key) {
            $this->assertTrue(input('?'.$key));
        }
        $this->assertFalse(input('?missing'));
        $this->assertFalse(input('?null'));
        $this->assertFalse(input('?empty', true));
        $this->assertTrue(input('?zero', true));
        $this->assertTrue(input('?get.query_only'));
        $this->assertFalse(input('?post.query_only'));
        $this->assertFalse((new ThinkRequest())->has('zero', 'get'));
    }

    private function bindRequest(Request $request): void
    {
        $this->app->instance('request', $request);
    }
}
