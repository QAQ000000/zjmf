<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Server\CustomException;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    public function test_html_response_uses_same_origin_frame_policy(): void
    {
        $response = $this->get('/up', [
            'Sec-Fetch-Dest' => 'iframe',
            'Sec-Fetch-Site' => 'same-origin',
        ])->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('Application up');

        $this->assertSecurityHeaders($response);
    }

    public function test_redirects_keep_their_status_and_destination(): void
    {
        Route::get('/__security-headers/fixtures/html/redirect', static fn () => redirect('/clientarea'));

        $response = $this->get('/__security-headers/fixtures/html/redirect')->assertStatus(302)->assertRedirect('/clientarea');

        $this->assertSecurityHeaders($response);
    }

    public function test_api_and_cross_origin_preflight_keep_their_cors_contract(): void
    {
        Route::get('/api/__security-headers/fixtures/json', static fn () => response()->json(['ok' => true]))->middleware('api');
        $origin = ['Origin' => 'https://integration.example.test'];
        $response = $this->getJson('/api/__security-headers/fixtures/json', $origin)->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertExactJson(['ok' => true]);
        $this->assertSecurityHeaders($response);

        $preflight = $this->options('/api/__security-headers/fixtures/json', [], $origin + ['Access-Control-Request-Method' => 'GET'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Allow-Methods', 'GET');
        $this->assertSecurityHeaders($preflight);
    }

    public function test_explicit_response_policies_are_preserved_without_duplicate_values(): void
    {
        $policies = [
            'X-Frame-Options' => ['DENY'],
            'X-Content-Type-Options' => ['nosniff'],
            'Referrer-Policy' => ['no-referrer'],
            'Content-Security-Policy' => ["frame-ancestors 'none'", "default-src 'self'"],
        ];
        Route::get('/__security-headers/fixtures/html/policies', static fn () => response('policy fixture', 200, $policies));

        $response = $this->get('/__security-headers/fixtures/html/policies')->assertOk()->assertContent('policy fixture');
        foreach ($policies as $name => $values) {
            $this->assertSame($values, $response->headers->all($name));
        }
    }

    public function test_exceptions_preserve_their_http_status_body_and_headers(): void
    {
        Route::get('/__security-headers/fixtures/errors/forbidden', static fn () => abort(403, 'Forbidden fixture', ['X-Frame-Options' => 'DENY']));
        Route::get('/__security-headers/fixtures/errors/server', static fn () => throw new \RuntimeException('Error fixture'));
        Route::get('/__security-headers/fixtures/errors/custom', static fn () => throw new CustomException('Custom fixture', 422));

        $this->assertSecurityHeaders($this->getJson('/__security-headers/fixtures/errors/forbidden')->assertForbidden()
            ->assertExactJson(['message' => 'Forbidden fixture']), 'DENY');
        $this->assertSecurityHeaders($this->get('/__security-headers/fixtures/errors/server')->assertInternalServerError());
        $this->assertSecurityHeaders($this->getJson('/__security-headers/fixtures/errors/custom')->assertStatus(400)
            ->assertExactJson(['status' => 422, 'msg' => 'Custom fixture']));
    }

    public function test_exception_handler_sets_defaults_when_the_middleware_is_not_entered(): void
    {
        $this->withoutMiddleware(SecurityHeaders::class);

        $this->assertSecurityHeaders($this->getJson('/__security-headers/fixtures/errors/missing')->assertNotFound());
    }

    private function assertSecurityHeaders(TestResponse $response, string $frameOptions = 'SAMEORIGIN'): void
    {
        $this->assertSame([$frameOptions], $response->headers->all('X-Frame-Options'));
        $this->assertSame(['nosniff'], $response->headers->all('X-Content-Type-Options'));
        $this->assertSame(['strict-origin-when-cross-origin'], $response->headers->all('Referrer-Policy'));
    }
}
