<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\ClientBootstrap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class DownloadController
{
    public function file(Request $request, int $id, ClientBootstrap $bootstrap): Response
    {
        $file = DB::table('downloads as d')->join('downloadcats as c', 'c.id', '=', 'd.category')
            ->where('d.id', $id)->where('d.hidden', 0)->where('c.hidden', 0)->first(['d.*']);
        if ($file === null) {
            return $this->missing();
        }
        $uid = (int) $request->attributes->get('uid', 0);
        if ($file->clientsonly && $uid <= 0) {
            return response()->json(['status' => 405, 'msg' => '请登录后下载'], 401);
        }
        if ($file->productdownload) {
            if ($uid <= 0 || ! in_array('products', $bootstrap->permissions($request), true)) {
                return response()->json(['status' => 403, 'msg' => '没有产品下载权限'], 403);
            }
            $owned = DB::table('host as h')->join('product_downloads as pd', 'pd.product_id', '=', 'h.productid')
                ->where('h.uid', $uid)->where('h.domainstatus', 'Active')->where('pd.download_id', $id)->exists();
            if (! $owned) {
                return response()->json(['status' => 403, 'msg' => '需要已激活的关联产品'], 403);
            }
        }
        if (($file->filetype ?? '') === 'remote') {
            $url = (string) ($file->locationname ?? '');
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                return $this->missing();
            }
            DB::table('downloads')->where('id', $id)->increment('downloads');

            return response()->json(['status' => 200, 'data' => ['redirect' => $url]]);
        }
        $root = realpath((string) config('client.download_root', UPLOAD_PATH_DWN.'support/'));
        $path = $root === false ? false : realpath($root.DIRECTORY_SEPARATOR.(string) $file->location);
        if ($path === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path) || ! is_readable($path)) {
            return $this->missing();
        }
        DB::table('downloads')->where('id', $id)->increment('downloads');

        return download($path, (string) (($file->locationname ?? '') ?: $file->title));
    }

    private function missing(): Response
    {
        return response()->json(['status' => 404, 'msg' => '文件不存在'], 404);
    }
}
