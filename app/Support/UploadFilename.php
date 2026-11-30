<?php

namespace App\Support;

final class UploadFilename
{
    public static function isDangerous(string $filename): bool
    {
        $basename = rtrim(basename(str_replace('\\', '/', $filename)));

        return preg_match('/\.(?:php\d*|phps|pht|phtml|phar|cgi|fcgi|pl|asp|aspx|jsp|jspx|shtml|htaccess|user\.ini)(?=\.|$)/i', $basename) === 1;
    }
}
