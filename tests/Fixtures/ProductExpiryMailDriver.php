<?php

namespace mail\digestfixture;

final class DigestfixturePlugin
{
    public static array $sent = [];
    public static bool $accept = true;

    public function send(array $payload): array
    {
        self::$sent[] = $payload;

        return self::$accept ? ['status' => 'success'] : ['status' => 'error', 'msg' => 'Fixture rejection'];
    }
}
