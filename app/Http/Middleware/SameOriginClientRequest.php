<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser-only SPA API boundary; identity continues to be verified by Check. */
final class SameOriginClientRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $fetchSite = $request->headers->get('Sec-Fetch-Site');
        if (($origin !== null && strcasecmp($origin, $request->getSchemeAndHttpHost()) !== 0)
            || ($fetchSite !== null && ! in_array($fetchSite, ['same-origin', 'none'], true))) {
            return response()->json(['status' => 403, 'msg' => 'Client API requests must use the same origin'], 403);
        }
        $authorization = $request->headers->get('Authorization');
        if ($authorization !== null && preg_match('/^Bearer [^ ]+$/iD', $authorization) !== 1) {
            return response()->json(['status' => 405, 'msg' => 'A Bearer token is required'], 401);
        }

        $request->headers->set('Accept', 'application/json');
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setVary(['Authorization', 'Cookie', 'Origin'], false);

        return $response;
    }
}
