<?php

namespace App\Services\Downloads;

use App\Http\Middleware\Check;
use App\Services\Logic\ProductDisplayCycle;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class DownloadAccess
{
    public static function clientId(): int
    {
        $request = request();
        $uid = (int) $request->attributes->get('uid');
        if ($uid > 0) {
            return ContactPermissions::allows($request, 'products') ? $uid : 0;
        }
        // Legacy download links carry a session JWT. Require the same verification as a login.
        $request = $request->duplicate();
        $jwt = $request->query('jwt');
        $check = new Check;
        if ($request->hasHeader('authorization')) {
            $auth = $check->checkToken($request);
        } elseif (is_string($jwt) && $jwt !== '') {
            $auth = $check->checkClientToken($request, $jwt);
        } else {
            return 0;
        }
        if (($auth['status'] ?? null) !== 1001) {
            return 0;
        }
        $uid = (int) $auth['id'];
        $request->attributes->set('uid', $uid);
        $request->attributes->set('contactid', $auth['contactid'] ?? 0);
        if (!ContactPermissions::allows($request, 'products')) {
            return 0;
        }

        return DB::table('clients')->where('id', $uid)->where('status', 1)->exists() ? $uid : 0;
    }

    public static function products(int $downloadId): array
    {
        return DB::table('product_downloads as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->where('d.download_id', $downloadId)->orderBy('d.id')->pluck('p.id')->map(static fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function ownsActiveProduct(int $uid, array $products): bool
    {
        return $uid > 0 && $products && DB::table('host')->where('uid', $uid)->where('domainstatus', 'Active')
            ->whereIn('productid', $products)->exists();
    }

    public static function purchaseHint(int $uid, array $products): array
    {
        $product = DB::table('products')->where('id', $products[0])->first(['id', 'name', 'pay_type']);
        $currency = ($uid > 0 ? DB::table('clients')->where('id', $uid)->value('currency') : null)
            ?: DB::table('currencies')->where('default', 1)->value('id');
        $price = (array) DB::table('pricing')->where('type', 'product')->where('relid', $products[0])
            ->where('currency', $currency)->first();
        $type = json_decode((string) ($product->pay_type ?? ''), true)['pay_type'] ?? '';
        $cycle = match ($type) {
            'free' => 'free',
            'hour', 'day', 'onetime' => ($price[$type] ?? -1) >= 0 ? $type : '',
            'recurring' => ProductDisplayCycle::select($price, includeShortCycles: false)['billingcycle'] ?? '',
            default => '',
        };
        $names = $product->name ?? '';

        return ['msg' => '您需要购买并激活产品'.$names.'才能下载此文件', 'type' => 2,
            'pid' => $products[0], 'cylcle' => $cycle];
    }
}
