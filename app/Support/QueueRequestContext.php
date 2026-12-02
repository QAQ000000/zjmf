<?php

namespace App\Support;

use Closure;

final class QueueRequestContext
{
    public static function capture(array $payload): array
    {
        $payload['queue_req'] ??= ['domain' => getDomain(), 'rootUrl' => getRootUrl()];

        return $payload;
    }

    public static function run(array $payload, Closure $callback): mixed
    {
        $attributes = request()->attributes;
        $context = [];
        foreach (['domain', 'rootUrl'] as $name) {
            if (isset($payload['queue_req'][$name])) {
                $context['queue_'.$name] = $payload['queue_req'][$name];
            }
        }

        $previous = array_intersect_key($attributes->all(), $context);
        $attributes->add($context);
        try {
            return $callback();
        } finally {
            foreach (array_keys($context) as $key) {
                $attributes->remove($key);
            }
            $attributes->add($previous);
        }
    }
}
