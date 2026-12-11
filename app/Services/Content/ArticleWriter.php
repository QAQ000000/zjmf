<?php

namespace App\Services\Content;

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
        return htmlspecialchars_decode($value ?? '', ENT_QUOTES);
    }
}
