<?php

namespace App\Services\Cart;

use App\Services\Http\DownstreamBinding;
use App\Support\ThinkDbBridge;
use Closure;
use think\Request;

/** Coordinate checkout without moving the writer's transaction or completion effects. */
final class CheckoutOrchestrator
{
    public function checkout(Request $request, Request $inputRequest, CheckoutChannel $channel, Closure $logFormats, CheckoutCallbacks $callbacks, ?CheckoutPageQuote $pageQuote = null): array
    {
        $uid = (int) $request->uid;
        if (!CheckoutCartInput::canOrder($uid, (int) $request->contactid)) {
            return $channel->error('forbidden');
        }
        $downstream = null;
        if ($request->is_api == 1) {
            try {
                $downstream = app(DownstreamBinding::class)->fromInput($inputRequest->post());
            } catch (\InvalidArgumentException $error) {
                return ['status' => $channel->errorStatus(), 'msg' => $error->getMessage()];
            }
            if ($downstream !== null && ($existing = findDownstreamHostForUser($uid, $downstream))) {
                return $channel->existingHost($existing['id']);
            }
        }
        $isDownstream = $downstream !== null;
        $payment = $inputRequest->post('payment', '');
        $checkout = $inputRequest->post('checkout', 0);
        $user = ThinkDbBridge::name('clients')->where('id', $uid)->find();
        if (!$user) {
            return $channel->error('client_missing');
        }
        $defaultPayment = $user['defaultgateway'] ?? '';
        $params = $inputRequest->param();
        try {
            $input = app(CheckoutCartInput::class)->prepare(
                $uid, $params, $channel === CheckoutChannel::Home ? 'pos' : 'position',
                $channel === CheckoutChannel::Home && !$isDownstream, $pageQuote,
            );
        } catch (\InvalidArgumentException $error) {
            return $channel->inputError($error->getMessage());
        }
        $error = app(CheckoutEligibility::class)->check($uid, $input['cart'], $user, $payment, $channel, $callbacks);
        if ($error !== null) {
            return $error;
        }
        if ($input['direct']) {
            $pageQuote = null;
        }
        $prepared = app(CheckoutProductItems::class)->prepare(
            $uid, $input['cart'], $user, $payment, $checkout, $input['direct'], $channel, $callbacks, $pageQuote,
        );
        if (isset($prepared['error'])) {
            return $prepared['error'];
        }
        if ($pageQuote !== null && !hash_equals(
            $pageQuote->version($prepared['currency'], $prepared['promo'], $prepared['total']),
            $params['checkout_version'],
        )) {
            return $channel->inputError(CheckoutPageQuote::CHANGED);
        }
        try {
            $order = app(CheckoutOrderWriter::class)->persist(
                uid: $uid,
                total: $prepared['total'],
                payment: $payment,
                defaultPayment: $defaultPayment,
                createInvoice: $prepared['create_invoice'],
                productItems: $prepared['product_items'],
                products: $prepared['products'],
                promo: $prepared['promo'],
                cartData: $input['remaining'],
                insertCart: $input['snapshot'] !== null && $input['snapshot']->stored === null,
                notes: $params['notes'] ?? null,
                downstream: $downstream,
                logFormats: $logFormats(),
                invoiceErrorMessage: $channel->message('invoice'),
                stockErrorMessage: $channel->stockError(...),
                cartSnapshot: $input['snapshot'],
            );
        } catch (\Throwable $error) {
            return ['status' => $channel->errorStatus(), 'msg' => $error->getMessage()];
        }
        if (isset($order['existing_host_id'])) {
            return $channel->existingHost($order['existing_host_id']);
        }
        if (isset($order['cart_changed'])) {
            return $channel->inputError('Cart has changed. Refresh and try again.');
        }
        if (!$input['direct'] && $channel === CheckoutChannel::Home && !$isDownstream) {
            ($callbacks->forgetGuestCart)();
        }
        $url = app(CheckoutCompletion::class)->run(
            $order, $prepared['total'], $prepared['product_items'], homeSmsFormat: $channel === CheckoutChannel::Home,
        );
        return $channel->success($order, $prepared['total'], $url, $isDownstream);
    }
}
