<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProductionErrorResponseTest extends TestCase
{
    public static function productionDebugSettings(): array
    {
        return ['debug disabled' => [false], 'debug accidentally enabled' => [true]];
    }

    #[DataProvider('productionDebugSettings')]
    public function test_production_exceptions_return_a_generic_response_and_log_its_trace_id(bool $debug): void
    {
        $this->withoutMiddleware();
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'app.debug' => $debug]);
        $log = Log::spy();
        Route::post('/api/test-production-error', static function (): never {
            throw new RuntimeException('private-error at '.__FILE__);
        });

        $json = $this->postJson('/api/test-production-error', ['password' => 'private-body'], [
            'Authorization' => 'Bearer private-header',
        ])->assertStatus(500);
        $traceId = $json->headers->get('X-Trace-Id');
        $this->assertMatchesRegularExpression('/\A[0-9a-f-]{36}\z/', (string) $traceId);
        $json->assertExactJson(['message' => 'Server Error', 'trace_id' => $traceId]);
        $log->shouldHaveReceived('error')->withArgs(static fn (string $message, array $context): bool =>
            str_contains($message, 'private-error') && ($context['trace_id'] ?? null) === $traceId)->once();

        $html = $this->post('/api/test-production-error', ['password' => 'private-body'], [
            'Accept' => 'text/html', 'Authorization' => 'Bearer private-header',
        ])->assertStatus(500)->assertSee('Server Error');
        $this->assertNotEmpty($html->headers->get('X-Trace-Id'));
        $this->assertNotSame($traceId, $html->headers->get('X-Trace-Id'));
        foreach (['private-error', 'private-body', 'private-header', __FILE__, 'RuntimeException'] as $secret) {
            $html->assertDontSee($secret);
        }
    }

    public function test_debugging_remains_available_outside_production(): void
    {
        $this->withoutMiddleware();
        $this->app->instance('env', 'local');
        config(['app.env' => 'local', 'app.debug' => true]);
        Log::spy();
        Route::post('/api/test-local-error', static function (): never {
            throw new RuntimeException('local-debug-marker');
        });

        $this->postJson('/api/test-local-error')->assertStatus(500)
            ->assertJsonPath('message', 'local-debug-marker')->assertJsonMissingPath('trace_id');
    }
}
