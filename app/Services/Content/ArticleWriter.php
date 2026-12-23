<?php

namespace App\Services\Content;

use App\Services\Theme\ThemeOutput;
use Illuminate\Support\Facades\DB;

final class ArticleWriter
{
    public function save(?int $id, array $metadata, ?string $html): int
    {
        if ($id === null) {
            $id = DB::table('news_menu')->insertGetId($metadata);
        } else {
            DB::table('news_menu')->where('id', $id)->update($metadata);
        }

        if ($html !== null) {
            DB::table('news')->updateOrInsert(['relid' => $id], ['content' => self::encodeBody($html)]);
        }

        return $id;
    }

    public static function encodeBody(string $html): string
    {
        return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function decodeBody(?string $value): string
    {
        $html = htmlspecialchars_decode($value ?? '', ENT_QUOTES);

        // TP5 stored complete editor documents twice escaped. Leave literal code in fragments alone.
        if (! str_starts_with(ltrim($html), '&lt;!DOCTYPE html&gt;')) {
            return $html;
        }

        $document = htmlspecialchars_decode($html, ENT_QUOTES);
        if (preg_match('~^\s*<!DOCTYPE html>\s*<html\b[^>]*>.*?<body\b[^>]*>(.*)</body>\s*</html>\s*$~is', $document, $matches)) {
            return ThemeOutput::html($matches[1]);
        }

        return $html;
    }
}
