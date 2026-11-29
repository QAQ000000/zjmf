<?php

namespace App\Http\Middleware;

use App\Support\SiteDataCache;
use Closure;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

final class DebugPagePerformance
{
    private bool $listening = false;

    private ?array $counts = null;

    public function handle(Request $request, Closure $next): Response
    {
        if (!config('app.debug') || $request->isMethod('HEAD')) {
            return $next($request);
        }

        $this->listen();
        $previousCounts = $this->counts;
        $this->counts = ['db_queries' => 0, 'cache_hits' => 0, 'cache_misses' => 0, 'cache_writes' => 0];
        $request->attributes->set(SiteDataCache::DEBUG_HITS_ATTRIBUTE, 0);
        $started = hrtime(true);

        try {
            $response = $next($request);
            $metrics = $this->counts + [
                'cache_reads' => $this->counts['cache_hits'] + $this->counts['cache_misses'],
                'request_cache_hits' => $request->attributes->get(SiteDataCache::DEBUG_HITS_ATTRIBUTE),
                'page_generation_ms' => round((hrtime(true) - $started) / 1_000_000, 2),
            ];
        } finally {
            $request->attributes->remove(SiteDataCache::DEBUG_HITS_ATTRIBUTE);
            $this->counts = $previousCounts;
        }

        return $this->appendConsoleMetrics($response, $metrics);
    }

    private function listen(): void
    {
        if ($this->listening) {
            return;
        }

        $events = [
            QueryExecuted::class => 'db_queries',
            CacheHit::class => 'cache_hits',
            CacheMissed::class => 'cache_misses',
            KeyWritten::class => 'cache_writes',
        ];
        foreach ($events as $event => $counter) {
            Event::listen($event, function () use ($counter): void {
                if ($this->counts !== null) {
                    $this->counts[$counter]++;
                }
            });
        }
        $this->listening = true;
    }

    private function appendConsoleMetrics(Response $response, array $metrics): Response
    {
        $headers = $response->headers;
        $mediaType = trim(explode(';', $headers->get('Content-Type', ''), 2)[0]);
        if ($response->getStatusCode() !== 200 || strcasecmp($mediaType, 'text/html') !== 0
            || $headers->has('Content-Encoding') || $headers->has('Content-Disposition')) {
            return $response;
        }

        $html = $response->getContent();
        if (!is_string($html) || !preg_match('/\A(?:\xEF\xBB\xBF)?\s*(?:<!doctype\s+html\b|<html[\s>])/i', $html)) {
            return $response;
        }
        $end = strripos($html, '</body>');
        if ($end === false) {
            return $response;
        }

        $script = '<script>console.info("[ZJMF] 页面性能", '.json_encode($metrics, JSON_THROW_ON_ERROR).');</script>';
        $response->setContent(substr_replace($html, $script, $end, 0));
        $headers->remove('Content-Length');
        $headers->remove('ETag');
        $headers->remove('Last-Modified');
        $headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
