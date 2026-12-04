<?php

/**
 * 获取用户货币数组
 * @param int  $uid  用户id
 * @return array 用户货币数组
 */
function getUserCurrency($uid)
{
	return app(\App\Services\Logic\Currencies::class)->getUserCurrency((int) $uid);
}

/**
 * 获取所有货币
 */
function get_currency()
{
	return app(\App\Services\Logic\Currencies::class)->getAllDecoded();
}

/**
 * 获取用户货币
 */
function get_user_currency($invoice_id)
{
	return app(\App\Services\Logic\Currencies::class)->getInvoiceCurrency((int) $invoice_id);
}

function priorityCurrency($uid, $currency = "")
{
	return app(\App\Services\Logic\Currencies::class)->priorityCurrency((int) $uid, $currency);
}

/**
 * 获取所有货币信息
 */
function getCurrencies()
{
	return app(\App\Services\Logic\Currencies::class)->getAllDecoded();
}

function getCurrencyRateByUid($uid)
{
	return app(\App\Services\Logic\Currencies::class)->getRateByUid((int) $uid);
}

/**
 * 转换货币
 * @param $amount:金额
 * @param $from: 原的货币id
 * @param $to: 转化的用户货币id
 * @param string $base_currency_exchange_rate
 * @return float|string
 * @throws
 */
function convert_currency($amount, $from, $to, $base_rate = "")
{
	return app(\App\Services\Logic\Currencies::class)->convertAmount($amount, $from, $to, $base_rate);
}

function getDefaultCurrencyId()
{
	return app(\App\Services\Logic\Currencies::class)->getDefaultCurrencyId();
}
