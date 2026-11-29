<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class DebugPagePerformanceTest extends TestCase
{
    private const HTML = '<!doctype html><html><body>Fixture page</body></html>';

    public function test_debug_html_logs_request_metrics_without_query_or_cache_payloads(): void
    {
        config(['app.debug' => true]);
        Cache::put('fixture-private-key', 'fixture-private-cache-value', 60);
        Route::get('/api/__test/performance/page', function () {
            DB::select('select ? as value', ['fixture-private-sql-value']);
            Cache::get('fixture-private-key');
            Cache::get('fixture-missing-key');
            for ($i = 0; $i < 2; $i++) {
                app(SiteDataCache::class)->remember('configuration', static fn () => DB::select('select 1'));
            }

            return response(self::HTML, headers: ['Content-Length' => strlen(self::HTML), 'ETag' => '"fixture"']);
        });

        $first = $this->get('/api/__test/performance/page')->assertOk()->assertHeaderMissing('Content-Length')->assertHeaderMissing('ETag');
        $this->assertStringContainsString('no-store', $first->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('fixture-private', $first->getContent());
        $this->assertStringContainsString('</script></body>', $first->getContent());
        $this->assertMetrics($first->getContent(), [2, 4, 1, 3, 1, 1]);

        $second = $this->get('/api/__test/performance/page')->assertOk();
        $this->assertMetrics($second->getContent(), [1, 4, 2, 2, 0, 1]);

        config(['app.debug' => false]);
        $this->get('/api/__test/performance/page')->assertOk()->assertContent(self::HTML)->assertHeader('ETag', '"fixture"');
    }

    public function test_debug_leaves_json_fragments_encoded_downloads_and_head_responses_unchanged(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/__test/performance/{type}', fn (string $type) => match ($type) {
            'json' => response()->json(['page' => self::HTML]),
            'fragment' => response('<p>Fixture fragment</p>'),
            'encoded' => response('fixture-encoded', headers: ['Content-Type' => 'text/html', 'Content-Encoding' => 'gzip']),
            'download' => response(self::HTML, headers: ['Content-Disposition' => 'attachment; filename="fixture.html"']),
            'stream' => response()->stream(fn () => print self::HTML, headers: ['Content-Type' => 'text/html']),
            default => response(self::HTML, headers: ['ETag' => '"fixture"']),
        });

        $this->get('/api/__test/performance/json')->assertExactJson(['page' => self::HTML]);
        $this->get('/api/__test/performance/fragment')->assertContent('<p>Fixture fragment</p>');
        $this->get('/api/__test/performance/encoded')->assertContent('fixture-encoded');
        $this->get('/api/__test/performance/download')->assertContent(self::HTML);
        $this->get('/api/__test/performance/stream')->assertStreamedContent(self::HTML);
        $this->head('/api/__test/performance/page')->assertContent('')->assertHeader('ETag', '"fixture"');
    }

    private function assertMetrics(string $content, array $expected): void
    {
        $this->assertSame(1, preg_match('/console\.info\("\[ZJMF\] 页面性能", (\{[^}]+\})\)/', $content, $match));
        $metrics = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertGreaterThanOrEqual(0, $metrics['page_generation_ms']);
        $this->assertSame($expected, [
            $metrics['db_queries'], $metrics['cache_reads'], $metrics['cache_hits'],
            $metrics['cache_misses'], $metrics['cache_writes'], $metrics['request_cache_hits'],
        ]);
    }
}
