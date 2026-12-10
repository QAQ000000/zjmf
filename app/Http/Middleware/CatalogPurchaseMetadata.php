<?php

namespace App\Http\Middleware;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicSite;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class CatalogPurchaseMetadata
{
    public function handle(Request $request, Closure $next): Response
    {
        $noIndex = !in_array($request->method(), ['GET', 'HEAD'], true)
            || $request->query->has('i') || $request->query('action') || $request->query('statuscart')
            || $request->query('keywords') || $request->query('pid');
        $alias = $request->route('alias');
        $gid = $request->query('gid');
        $response = $next($request);
        if ($noIndex) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
            return $response;
        }
        if (!$response->isSuccessful() || !CatalogPublicationSchema::available()) {
            return $response;
        }
        if (!is_string($alias) && !(is_scalar($gid) && ctype_digit((string) $gid))) {
            return $response;
        }
        $query = DB::table('product_groups as g')->join('product_first_groups as f', 'g.gid', '=', 'f.id')
            ->join('catalog_publications as cp', fn ($join) => $join->on('cp.subject_id', '=', 'g.id')->where('cp.subject_type', 'group'))
            ->where('cp.publish_mode', 'on')->where('g.hidden', 0)->where('f.hidden', 0)->where('g.order_frm_tpl', '<>', 'uuid');
        if (is_string($alias)) {
            $query->where(fn ($where) => $where->where('g.alias', $alias)->orWhere('g.id', $alias));
        } else {
            $query->where('g.id', $gid);
        }
        if ($id = $query->value('g.id')) {
            $response->headers->set('Link', '<'.app(PublicSite::class)->url('/catalog/groups/'.$id).'>; rel="canonical"');
        }
        return $response;
    }
}
