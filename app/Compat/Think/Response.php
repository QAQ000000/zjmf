<?php

namespace think;

class Response
{
    public static function create(mixed $data = '', string $type = '', int $code = 200, array $header = [], array $options = []): mixed
    {
        if (strtolower($type) === 'json') {
            return response()->json($data, $code, $header);
        }
        return response($data, $code, $header);
    }
}
