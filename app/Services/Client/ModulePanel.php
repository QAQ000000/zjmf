<?php

namespace App\Services\Client;

use DOMDocument;
use DOMElement;

/** Read-only plugin content: legacy script/POST interfaces require explicit module adapters. */
final class ModulePanel
{
    private const ELEMENTS = ['a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'code', 'col', 'colgroup', 'dd', 'del',
        'details', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i',
        'li', 'ol', 'p', 'pre', 's', 'small', 'span', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'td', 'th', 'thead', 'tr', 'u', 'ul'];

    public function document(string $html, string $bearer): string
    {
        if ($bearer !== '') {
            $html = str_replace([$bearer, rawurlencode($bearer), urlencode($bearer)], '[credential removed]', $html);
        }
        $html = preg_replace('/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\b/', '[credential removed]', $html);
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $this->clean($document->documentElement);
            $body = $document->getElementsByTagName('body')->item(0);
            $content = '';
            foreach ($body?->childNodes ?? [] as $node) {
                $content .= $document->saveHTML($node);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return '<!doctype html><html><head><meta charset="UTF-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'; frame-src \'none\'">'
            .'<meta name="referrer" content="no-referrer"><style>body{margin:20px;font:14px/1.7 system-ui,sans-serif;color:#334155;background:#fff;overflow-wrap:anywhere}table{border-collapse:collapse;width:100%}td,th{padding:8px;border:1px solid #e2e8f0}pre{white-space:pre-wrap}h1,h2,h3{color:#1e293b}</style></head><body>'.$content.'</body></html>';
    }

    private function clean(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if (! $node instanceof DOMElement) {
                if ($node->nodeType !== XML_TEXT_NODE) {
                    $parent->removeChild($node);
                }

                continue;
            }
            $tag = strtolower($node->tagName);
            if (! in_array($tag, [...self::ELEMENTS, 'head', 'body', 'html'], true)) {
                $parent->removeChild($node);

                continue;
            }
            foreach (iterator_to_array($node->attributes) as $attribute) {
                if (! in_array(strtolower($attribute->name), ['colspan', 'rowspan', 'scope'], true)
                    || preg_match('/^[a-zA-Z0-9]{1,16}$/D', $attribute->value) !== 1) {
                    $node->removeAttribute($attribute->name);
                }
            }
            $this->clean($node);
        }
    }
}
