<?php

namespace App\Services\Bots;

use DOMDocument;
use DOMElement;
use PHPMailer\PHPMailer\PHPMailer;

final class BotText
{
    public static function plain(string $html): string
    {
        if (preg_match('/\A\s*&lt;(?:!doctype|html|body|div|p|table|h[1-6]|span|br|b|strong)\b/i', $html)) {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (!preg_match('/<\/?[a-z][^>]*>/i', $html)) {
            return trim(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach (iterator_to_array($document->getElementsByTagName('a')) as $link) {
                $href = $link->getAttribute('href');
                if (preg_match('~^https?://~i', $href) && $href !== trim($link->textContent)) {
                    $link->appendChild($document->createTextNode(' ('.$href.')'));
                }
            }
            foreach (iterator_to_array($document->getElementsByTagName('*')) as $element) {
                if ($element instanceof DOMElement && in_array(strtolower($element->tagName),
                    ['br', 'p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4', 'hr'], true)) {
                    $element->parentNode?->insertBefore($document->createTextNode("\n"), $element->nextSibling);
                }
                if ($element->tagName === 'td') {
                    $element->appendChild($document->createTextNode(' '));
                }
            }
            $mail = new PHPMailer();
            $mail->CharSet = 'UTF-8';
            $text = $mail->html2text($document->saveHTML());
            $text = preg_replace('/[\h\x{00a0}]+/u', ' ', $text);

            return trim(preg_replace('/\n[ \t]*\n(?:[ \t]*\n)+/u', "\n\n", $text));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** Telegram counts UTF-16 code units, not UTF-8 bytes. */
    public static function parts(string $text, int $limit = 4000): array
    {
        $parts = [];
        $part = '';
        $units = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            $length = strlen(mb_convert_encoding($character, 'UTF-16LE', 'UTF-8')) / 2;
            if ($units + $length > $limit) {
                $parts[] = $part;
                $part = '';
                $units = 0;
            }
            $part .= $character;
            $units += $length;
        }
        if ($part !== '') {
            $parts[] = $part;
        }

        return $parts;
    }
}
