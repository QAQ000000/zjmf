<?php

namespace Tests\Support;

use PHPUnit\Framework\Assert;

/** Compare delivered markup; ignore formatting whitespace, never discard script/style bodies. */
final class ThemeHtmlContract
{
    /** Refreshing the fixture is an explicit step: run the suite with ZJMF_UPDATE_THEME_CONTRACTS=1. */
    public static function isUpdating(): bool
    {
        return getenv('ZJMF_UPDATE_THEME_CONTRACTS') === '1';
    }

    /** Record one rendered contract so the fixture can follow an intentional markup change. */
    public static function record(string $test, string $key, array $actual): void
    {
        $path = __DIR__.'/../Fixtures/native-theme-contracts.json';
        $fixtures = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $fixtures[class_basename($test)][$key] = $actual;
        file_put_contents($path, self::format($fixtures));
    }

    private static function format(array $fixtures): string
    {
        $json = json_encode($fixtures, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        // JSON_PRETTY_PRINT indents with four spaces; the fixture keeps two.
        $json = preg_replace_callback('/^( +)/m', static fn (array $matches): string => str_repeat(' ', intdiv(strlen($matches[1]), 2)), $json);

        return $json."\n";
    }

    public static function keys(string $test): array
    {
        return array_keys(self::baselines($test));
    }

    public static function baseline(string $test, string $key): array
    {
        return self::baselines($test)[$key] ?? throw new \LogicException("Missing theme contract: {$test}/{$key}");
    }

    private static function baselines(string $test): array
    {
        static $fixtures;
        $fixtures ??= json_decode(file_get_contents(__DIR__.'/../Fixtures/native-theme-contracts.json'), true, flags: JSON_THROW_ON_ERROR);

        return $fixtures[class_basename($test)];
    }

    public static function normalize(string $html): string
    {
        // HTML comments are inert DOM content; native templates remove executable dead directives.
        $html = preg_replace('/<!--.*?-->/s', '', $html);
        $protected = [];
        $html = preg_replace_callback('~<(script|style|pre|textarea)\b[^>]*>.*?</\1\s*>~is', static function ($match) use (&$protected) {
            $key = '<THEMEPROTECTED'.count($protected).'END>';
            // Unicode/slash encodings in inline JS are semantically equal; no script is removed.
            $markup = preg_replace_callback('/\\\\u([0-9a-f]{4})/i', static fn ($m) => mb_chr(hexdec($m[1]), 'UTF-8'), $match[0]);
            $markup = str_replace('\\/', '/', $markup);
            $protected[$key] = str_replace(["\r\n", "\r"], "\n", trim($markup));
            return $key;
        }, $html);
        $html = preg_replace('/\s+/', ' ', str_replace(["\r\n", "\r"], "\n", $html));
        $html = preg_replace('/>\s+</', '><', $html);
        return strtr(trim($html), $protected);
    }

    public static function describe(string $html): array
    {
        $html = preg_replace([
            '~(<meta name="csrf-token" content=")[^"]+(">)~',
            '~(<input\b[^>]*\bname="_token"[^>]*\bvalue=")[^"]+(")~',
        ], '${1}fixture-csrf-token${2}', $html);
        $html = self::normalize($html);
        $scripts = $styles = [];
        $markup = preg_replace_callback('~<(script|style)\b[^>]*>.*?</\1\s*>~is', static function ($match) use (&$scripts, &$styles): string {
            $digest = hash('sha256', $match[0]);
            if (strtolower($match[1]) === 'script') {
                $scripts[] = $digest;
                return '<script-'.count($scripts).'></script-'.count($scripts).'>';
            }
            $styles[] = $digest;
            return '<style-'.count($styles).'></style-'.count($styles).'>';
        }, $html);

        return ['markup' => hash('sha256', $markup), 'scripts' => $scripts, 'styles' => $styles];
    }

    public static function normalizeQruserAssetVersions(string $html): string
    {
        $html = preg_replace_callback('~(href="/themes/clientarea/QRuser/assets_custom/css/Dark-Theme\.css)\?v=([a-f0-9]{12})"~', static function (array $match): string {
            Assert::assertSame(substr(hash_file('sha256', public_path('themes/clientarea/QRuser/assets_custom/css/Dark-Theme.css')), 0, 12), $match[2]);
            return $match[1].'"';
        }, $html);
        return preg_replace_callback(
            '~((?:href|src)=")(/themes/clientarea/QRuser/(?:assets_custom/css/(?:theme-(?:tokens|components|layout|finance)|article)\.css|assets/js/(?:theme-mode|qruser-finance-sort|qruser-renew-promo)\.js))([^"]*)"~',
            static function (array $match): string {
                $filename = public_path(ltrim($match[2], '/'));
                Assert::assertFileIsReadable($filename);
                Assert::assertSame('?v='.substr(hash_file('sha256', $filename), 0, 12), $match[3], $match[2]);
                return $match[1].$match[2].'?v=fixture"';
            },
            $html,
        );
    }
}
