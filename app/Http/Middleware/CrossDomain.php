<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CrossDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!in_array('web', $request->route()?->middleware() ?? [], true)) {
            return $response;
        }

        $response->setVary('Origin', false);
        $origin = $request->header('Origin');
        if ($origin === null || strcasecmp($origin, $request->getSchemeAndHttpHost()) !== 0) {
            return $response;
        }

        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, If-Match, If-Modified-Since, If-None-Match, If-Unmodified-Since, X-CSRF-TOKEN, X-Requested-With');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PATCH, PUT, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Credentials', 'true');

        return $response;
    }
}
