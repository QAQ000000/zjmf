<?php

namespace App\Support\Credentials;

final class HostNotes
{
    public static function redact(string $notes): string
    {
        // Match the former termination snapshot, including its trailing fields.
        // Passwords may span several lines. Do not cross into another snapshot.
        $pattern = <<<'REGEX'
            ~(*ANYCRLF)(*BSR_ANYCRLF)(?mx)
            ^产品名称：[^\r\n]*\R
            IP地址：[^\r\n]*\R
            附加IP：[^\r\n]*\R
            主机名：[^\r\n]*\R
            用户名：[^\r\n]*\R
            \K密码：[^\r\n]*\R
            (?:(?!产品名称：)[^\r\n]*\R)*?
            (?=操作系统：[^\r\n]*\R端口：-?[0-9]+\RID：-?[0-9]+$)
            ~
            REGEX;

        return preg_replace($pattern, '', $notes) ?? $notes;
    }
}
