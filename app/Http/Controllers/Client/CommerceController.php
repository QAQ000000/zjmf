<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\OpenApi\CartController as LegacyCart;
use App\Http\Controllers\OpenApi\PayController as LegacyPay;
use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\CheckoutProductQuote;
use App\Services\Client\CommerceCatalog;
use App\Services\Client\ClientBootstrap;
use App\Services\Client\InvoiceCreditSummary;
use App\Services\Client\PaymentIntent;
use App\Services\Logic\Shop;
use App\Support\ClientRequestRecord;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** SPA adapter: the existing transactional checkout/payment services remain authoritative. */
class CommerceController
{
    public function __construct(private CommerceCatalog $catalogue) {}

    public function catalog(Request $request): JsonResponse
    {
        return $this->ok($this->catalogue->catalogue($this->uid($request)));
    }

    public function configuration(Request $request, int $product): JsonResponse
    {
        $row = $this->product($product);

        return $this->ok($this->catalogue->configuration($row, $this->uid($request), $this->cycle($request)));
    }

    public function quote(Request $request, int $product): JsonResponse
    {
        $this->product($product);
        $data = $this->validate($request, [
            'billingcycle' => 'required|string', 'configoption' => 'sometimes|array', 'configoption.*' => 'nullable', 'qty' => 'required|integer|min:1|max:10000',
        ]);
        $uid = $this->uid($request);
        $currency = getUserCurrency($uid);
        $calculator = app(CheckoutProductQuote::class);
        $quote = $calculator->quote($product, $data['billingcycle'], $data['configoption'] ?? [], $uid, (int) ($currency['id'] ?? 0));
        if (isset($quote['error'])) {
            return $this->failure('商品周期或配置无效，请重新选择');
        }
        $price = $quote['price'];
        $qty = (int) $data['qty'];

        return $this->ok([
            'currency' => $currency, 'billingcycle' => $quote['cycle'], 'quantity' => $qty,
            'total' => bcmul($price['total'], $qty, 2), 'sale_total' => bcmul($price['sale_total'], $qty, 2),
            'setup_fee' => bcmul($price['sale_setup'], $qty, 2), 'details' => $calculator->productFields($quote, $qty),
        ]);
    }

    public function cart(Request $request): JsonResponse
    {
        $shop = $this->shop($request);

        return $this->ok($this->cartProjection($shop, $request));
    }

    public function add(Request $request): Response
    {
        $data = $this->lineInput($request);
        $this->product((int) $data['pid']);

        return $this->delegate($request, LegacyCart::class, 'addGoods', $data);
    }

    public function editPage(Request $request, int $position): JsonResponse
    {
        $shop = $this->shop($request);
        $line = $this->line($shop, $position);
        $data = $this->catalogue->configuration($this->product((int) $line['pid']), $this->uid($request), $line['billingcycle']);
        $data['values'] = $line;
        $data['position'] = $position;
        $data['revision'] = $this->revision($shop);

        return $this->ok($data);
    }

    public function edit(Request $request, int $position): Response
    {
        $line = $this->line($this->shop($request), $position);
        $this->product((int) $line['pid']);
        $data = $this->lineInput($request, $line);
        $data['position'] = $position;

        return $this->delegate($request, LegacyCart::class, 'cartEdit', $data);
    }

    public function quantity(Request $request, int $position): JsonResponse
    {
        $data = $this->validate($request, ['qty' => 'required|integer|min:1|max:10000']);
        $shop = $this->shop($request);
        $this->line($shop, $position);
        $result = $shop->modifyQty($position, (int) $data['qty']);

        return ($result['status'] ?? '') === 'success' ? $this->ok($this->cartProjection($shop, $request)) : $this->failure($result['msg'] ?? '修改数量失败');
    }

    public function remove(Request $request, int $position): JsonResponse
    {
        $shop = $this->shop($request);
        $this->line($shop, $position);
        $shop->removeProduct([$position]);

        return $this->ok($this->cartProjection($shop, $request));
    }

    public function clear(Request $request): JsonResponse
    {
        $shop = $this->shop($request);
        $positions = array_keys($shop->getShoppingCart()['products'] ?? []);
        if ($positions) {
            $shop->removeProduct($positions);
        }

        return $this->ok($this->cartProjection($shop, $request));
    }

    public function promotion(Request $request): JsonResponse
    {
        $data = $this->validate($request, ['promo' => 'required|string|max:128']);
        $shop = $this->shop($request);
        $result = $shop->addPromo($data['promo']);

        return ($result['status'] ?? '') === 'success' ? $this->ok($this->cartProjection($shop, $request)) : $this->failure($result['msg'] ?? '优惠码不可用');
    }

    public function removePromotion(Request $request): JsonResponse
    {
        $shop = $this->shop($request);
        $shop->removePromo();

        return $this->ok($this->cartProjection($shop, $request));
    }

    public function checkout(Request $request): Response
    {
        // An omitted legacy position means the whole cart; never permit that fallback here.
        $data = $this->validate($request, [
            'positions' => 'required|array|min:1', 'positions.*' => 'required|integer|min:0|distinct',
            'revision' => 'required|string|size:64', 'payment' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:200',
            'terms' => 'required|accepted',
        ]);
        $shop = $this->shop($request);
        if (! hash_equals($this->revision($shop), $data['revision'])) {
            return $this->failure('购物车已变化，请刷新后重新确认', 409);
        }
        $products = $shop->getShoppingCart()['products'] ?? [];
        $selected = CheckoutCartInput::selectPositions($products, $data['positions']);
        if (count($selected) !== count($data['positions'])) {
            return $this->failure('所选商品已变化，请刷新购物车', 409);
        }

        // Only these validated fields enter the mature order writer. In particular no cart_data/uid/is_api from the browser.
        return $this->delegate($request, LegacyCart::class, 'cartCheckout', [
            'position' => array_keys($selected), 'payment' => $data['payment'] ?? '', 'notes' => $data['notes'] ?? '',
        ]);
    }

    public function invoice(Request $request, int $invoice): Response
    {
        $row = $this->ownedInvoice($request, $invoice);
        $detail = array_intersect_key($row, array_flip(['id', 'status', 'payment_status', 'total', 'subtotal', 'credit', 'payment', 'create_time', 'paid_time', 'due_time', 'use_credit_limit']));
        $detail['status_zh'] = config('invoice_payment_status')[$row['status']] ?? $row['status'];

        return $this->ok([
            'detail' => $detail,
            'invoice_items' => DB::table('invoice_items')->where('invoice_id', $invoice)->where('uid', $this->uid($request))->where('delete_time', 0)->orderBy('id')->get(['description', 'amount', 'type'])->map(fn ($item) => (array) $item)->all(),
            'gateway_list' => gateway_list_openapi(), 'currency' => getUserCurrency($this->uid($request)),
            'credit' => (string) (ClientRequestRecord::read($this->uid($request))['credit'] ?? '0.00'),
            'client' => app(InvoiceCreditSummary::class)->forClient($this->uid($request)),
        ]);
    }

    public function payment(Request $request, int $invoice): JsonResponse
    {
        $this->ownedInvoice($request, $invoice);
        $data = $this->validate($request, ['payment' => 'required|string|max:100', 'prepare_only' => 'sometimes|boolean']);
        if (! in_array($data['payment'], array_column(gateway_list_openapi(), 'name'), true)) {
            return $this->failure('请选择有效的支付方式');
        }
        $response = $this->delegate($request, LegacyPay::class, 'pay', [
            'invoiceid' => $invoice, 'payment' => $data['payment'], 'flag' => (int) ($data['prepare_only'] ?? false),
        ]);
        $payload = json_decode($response->getContent(), true);
        if (($payload['status'] ?? 0) !== 200) {
            return response()->json($payload, $response->getStatusCode());
        }
        $summary = $payload['data'];
        $html = $summary['pay_html'] ?? null;
        unset($summary['pay_html']);
        if ($html !== null) {
            try {
                $summary['intent'] = app(PaymentIntent::class)->fromGateway($html);
            } catch (InvalidArgumentException $e) {
                return $this->failure($e->getMessage());
            }
        }

        return $this->ok($summary);
    }

    public function status(Request $request, int $invoice): JsonResponse
    {
        $row = $this->ownedInvoice($request, $invoice);
        $state = ($row['payment_status'] ?? '') === 'Paid' || ($row['status'] ?? '') === 'Paid' ? 'paid' : 'pending';
        if (in_array($row['status'] ?? '', ['Cancelled', 'Refunded'], true)) {
            $state = 'closed';
        }
        $hosts = $state === 'paid' ? DB::table('invoice_items')->where('invoice_id', $invoice)->where('uid', $this->uid($request))->where('type', 'host')->pluck('rel_id')->map(fn ($id) => (int) $id)->all() : [];

        return $this->ok(['state' => $state, 'host_ids' => $hosts, 'invoice_id' => $invoice]);
    }

    public function balance(Request $request, int $invoice): Response
    {
        $this->ownedInvoice($request, $invoice);

        return $this->delegate($request, LegacyPay::class, 'fund', ['id' => $invoice, 'use_credit' => 1]);
    }

    public function removeBalance(Request $request, int $invoice): Response
    {
        $this->ownedInvoice($request, $invoice);

        return $this->delegate($request, LegacyPay::class, 'fundDelete', ['id' => $invoice]);
    }

    public function credit(Request $request, int $invoice): Response
    {
        $this->ownedInvoice($request, $invoice);

        return $this->delegate($request, LegacyPay::class, 'credit', ['id' => $invoice, 'use_credit_limit' => 1]);
    }

    private function cartProjection(Shop $shop, Request $request): array
    {
        // Pricing normalizes its private in-memory copy; revision tracks the persisted/cookie cart, not that projection.
        $revision = $this->revision($shop);
        $raw = $shop->getShoppingCart();
        $page = $shop->getShopPageData();
        $configuration = $this->catalogue->cartConfigurations($shop->getShoppingCart() ?? []);
        $items = [];
        foreach ($page['cart_products'] ?? [] as $position => $line) {
            unset($line['password']);
            $line['position'] = (int) $position;
            $line['configuration'] = $configuration[$position] ?? [];
            $line['editable'] = true;
            $items[] = $line;
        }

        return [
            ...$this->cartAccount($request),
            'items' => $items, 'currency' => $page['currency'], 'total' => $page['total_price'] ?? '0.00',
            'promotion' => $page['promo'] ?? null, 'promotion_error' => $page['promo_error_desc'] ?? '',
            'revision' => $revision, 'gateways' => gateway_list_openapi(), 'default_gateway' => getGateway($this->uid($request)) ?? '',
            'raw_count' => count($raw['products'] ?? []),
        ];
    }

    private function cartAccount(Request $request): array
    {
        $client = ClientRequestRecord::read($this->uid($request));
        if ($client === null) {
            return ['account' => null, 'finance' => null];
        }
        $permissions = app(ClientBootstrap::class)->permissions($request);
        $profile = in_array('profile', $permissions, true);
        $finance = null;
        if (in_array('invoices', $permissions, true)) {
            $credit = app(InvoiceCreditSummary::class)->forClient($this->uid($request));
            $finance = [
                'balance' => number_format((float) ($client['credit'] ?? 0), 2, '.', ''),
                'credit_enabled' => (bool) $credit['is_open_credit_limit'],
                'credit_balance' => $credit['credit_limit_balance'],
            ];
        }

        return [
            'account' => [
                'username' => (string) ($client['username'] ?? ''),
                'email' => $profile ? (string) ($client['email'] ?? '') : '',
                'phonenumber' => $profile ? (string) ($client['phonenumber'] ?? '') : '',
                'address' => $profile ? (string) ($client['address1'] ?? '') : '',
            ],
            'finance' => $finance,
        ];
    }

    private function lineInput(Request $request, array $existing = []): array
    {
        $data = $this->validate($request, [
            'pid' => $existing ? 'sometimes|integer|min:1' : 'required|integer|min:1',
            'billingcycle' => 'required|string|max:32', 'qty' => 'required|integer|min:1|max:10000',
            'configoption' => 'sometimes|array', 'customfield' => 'sometimes|array', 'os' => 'sometimes|array',
            'host' => 'sometimes|string|max:253', 'password' => 'sometimes|string|max:200', 'hostid' => 'sometimes|integer|min:0',
        ]);
        foreach (['configoption', 'customfield', 'os'] as $key) {
            foreach ($data[$key] ?? [] as $value) {
                if ($value !== null && ! is_scalar($value)) {
                    throw new HttpResponseException($this->failure('商品配置必须为简单值'));
                }
            }
        }

        return $data + [
            'pid' => $existing['pid'] ?? 0, 'serverid' => 0, 'checkout' => 0,
            'configoption' => [], 'customfield' => [], 'os' => [],
            'host' => $existing['host'] ?? '', 'password' => $existing['password'] ?? '', 'hostid' => $existing['hostid'] ?? 0,
            'currencyid' => (int) (getUserCurrency($this->uid($request))['id'] ?? 0),
        ];
    }

    private function delegate(Request $request, string $controller, string $method, array $data): Response
    {
        // Legacy services resolve the current Laravel request; discard unvalidated input while retaining trusted attributes.
        $request->query->replace([]);
        $request->replace($data);
        $request->request->replace($data);

        return app($controller)->{$method}();
    }

    private function shop(Request $request): Shop
    {
        return app()->make(Shop::class, ['uid' => $this->uid($request)]);
    }

    private function revision(Shop $shop): string
    {
        return hash_hmac('sha256', json_encode($shop->getShoppingCart() ?? [], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function line(Shop $shop, int $position): array
    {
        $line = $shop->getShoppingCart()['products'][$position] ?? null;
        if (! is_array($line)) {
            throw new HttpResponseException($this->failure('购物车商品不存在', 404));
        }

        return $line;
    }

    private function ownedInvoice(Request $request, int $id): array
    {
        $row = DB::table('invoices')->where('id', $id)->where('uid', $this->uid($request))->where('delete_time', 0)->where('is_delete', 0)->first();
        if (! $row) {
            throw new HttpResponseException($this->failure('账单不存在', 404));
        }

        return (array) $row;
    }

    private function product(int $id): array
    {
        $row = $this->catalogue->visibleProduct($id);
        if (! $row) {
            throw new HttpResponseException($this->failure('商品不存在或已下架', 404));
        }

        return $row;
    }

    private function uid(Request $request): int
    {
        return (int) $request->attributes->get('uid', 0);
    }

    private function cycle(Request $request): string
    {
        return is_string($request->input('billingcycle')) ? $request->input('billingcycle') : '';
    }

    private function validate(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            throw new HttpResponseException($this->failure($validator->errors()->first()));
        }

        return $validator->validated();
    }

    private function ok(array $data = []): JsonResponse
    {
        return response()->json(['status' => 200, 'msg' => '请求成功', 'data' => $data]);
    }

    private function failure(string $message, int $status = 400): JsonResponse
    {
        return response()->json(['status' => $status, 'msg' => $message], $status);
    }
}
