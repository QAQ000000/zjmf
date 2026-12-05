<?php

namespace App\Services\Billing\Admin;

use Closure;

/** Keeps the original facade state, overrides and helper resolution. */
final class InvoiceContext
{
    public function __construct(
        private readonly Closure $request, private readonly Closure $user, private readonly Closure $str, private readonly Closure $lang,
        private readonly Closure $mayAccessClient, private readonly Closure $mayAccessClientId, private readonly Closure $restrictsClientScope,
        private readonly array $effects,
    ) {}

    public function request()
    {
        return ($this->request)();
    }

    public function user()
    {
        return ($this->user)();
    }

    public function str()
    {
        return ($this->str)();
    }

    public function lang()
    {
        return ($this->lang)();
    }

    public function mayAccessClient(...$arguments)
    {
        return ($this->mayAccessClient)(...$arguments);
    }

    public function mayAccessClientId(...$arguments)
    {
        return ($this->mayAccessClientId)(...$arguments);
    }

    public function restrictsClientScope(...$arguments)
    {
        return ($this->restrictsClientScope)(...$arguments);
    }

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

    public function get_product_condition(...$arguments)
    {
        return ($this->effects['get_product_condition'])(...$arguments);
    }

    public function get_system_lang(...$arguments)
    {
        return ($this->effects['get_system_lang'])(...$arguments);
    }

    public function getNextTime(...$arguments)
    {
        return ($this->effects['getNextTime'])(...$arguments);
    }

    public function trace(...$arguments)
    {
        return ($this->effects['trace'])(...$arguments);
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
