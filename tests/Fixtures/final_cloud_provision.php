<?php

namespace app\common\model;

// Loaded before application bootstrap in a separate PHPUnit process so the
// legacy alias can return malformed module metadata without changing its DB.
class HostModel
{
    public static array $parameters = [];

    public function getProvisionParams($id): array
    {
        return self::$parameters;
    }
}
