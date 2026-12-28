<?php

namespace App\Services\Logic;

/** Keeps the original facade state, overrides and helper resolution. */
final class InvoiceContext
{
    public function __construct(public readonly Invoices $invoices) {}

    public function credit_log(...$arguments)
    {
        return credit_log(...$arguments);
    }

    public function active_log_final(...$arguments)
    {
        return active_log_final(...$arguments);
    }

    public function check_type_is_use(...$arguments)
    {
        return check_type_is_use(...$arguments);
    }

    public function getNextTime(...$arguments)
    {
        return getNextTime(...$arguments);
    }

    public function getConfig(...$arguments)
    {
        return getConfig(...$arguments);
    }

    public function dcim_callback(...$arguments)
    {
        return dcim_callback(...$arguments);
    }

    public function asyncCurlMulti(...$arguments)
    {
        return asyncCurlMulti(...$arguments);
    }

    public function get_client_ip6(...$arguments)
    {
        return get_client_ip6(...$arguments);
    }

    public function getReceiveAdmin(...$arguments)
    {
        return getReceiveAdmin(...$arguments);
    }

    public function get_product_condition(...$arguments)
    {
        return get_product_condition(...$arguments);
    }

    public function date(...$arguments)
    {
        return date(...$arguments);
    }

    public function time(...$arguments)
    {
        return time(...$arguments);
    }
}
