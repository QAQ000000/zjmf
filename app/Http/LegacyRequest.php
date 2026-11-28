<?php

namespace App\Http;

use Illuminate\Http\Request;

/** Preserve legacy property reads without falling back to client-supplied identity fields. */
class LegacyRequest extends Request
{
    private const IDENTITY_ATTRIBUTES = ['uid', 'contactid', 'uname', 'is_api', 'admin_id'];

    public function __get($key)
    {
        if (in_array($key, self::IDENTITY_ATTRIBUTES, true)) {
            return $this->attributes->get($key);
        }

        return parent::__get($key);
    }

    public function offsetExists($offset): bool
    {
        return in_array($offset, self::IDENTITY_ATTRIBUTES, true)
            ? $this->attributes->has($offset)
            : parent::offsetExists($offset);
    }
}
