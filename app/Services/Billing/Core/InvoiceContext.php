<?php

namespace App\Services\Billing\Core;

use Closure;

/** Keeps the original facade state, overrides and helper resolution. */
final class InvoiceContext
{
    public function __construct(public readonly \App\Services\Logic\Invoices $invoices, private readonly array $effects) {}

    public function hook(...$arguments)
    {
        return ($this->effects['hook'])(...$arguments);
    }

    public function credit_log(...$arguments)
    {
        return ($this->effects['credit_log'])(...$arguments);
    }

    public function active_log_final(...$arguments)
    {
        return ($this->effects['active_log_final'])(...$arguments);
    }

    public function check_type_is_use(...$arguments)
    {
        return ($this->effects['check_type_is_use'])(...$arguments);
    }

    public function getNextTime(...$arguments)
    {
        return ($this->effects['getNextTime'])(...$arguments);
    }

    public function getConfig(...$arguments)
    {
        return ($this->effects['getConfig'])(...$arguments);
    }

    public function dcim_callback(...$arguments)
    {
        return ($this->effects['dcim_callback'])(...$arguments);
    }

    public function asyncCurlMulti(...$arguments)
    {
        return ($this->effects['asyncCurlMulti'])(...$arguments);
    }

    public function get_client_ip6(...$arguments)
    {
        return ($this->effects['get_client_ip6'])(...$arguments);
    }

    public function getReceiveAdmin(...$arguments)
    {
        return ($this->effects['getReceiveAdmin'])(...$arguments);
    }

    public function get_product_condition(...$arguments)
    {
        return ($this->effects['get_product_condition'])(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->effects['date'])(...$arguments);
    }

    public function time(...$arguments)
    {
        return ($this->effects['time'])(...$arguments);
    }

}
