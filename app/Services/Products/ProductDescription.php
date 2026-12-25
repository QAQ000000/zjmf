<?php

namespace App\Services\Products;

use App\Services\Theme\ThemeOutput;
use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Parser\MarkdownParser;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter;

/** The editor, cart and public catalogue share the original products.description field. */
final class ProductDescription
{
    public static function markdown(?string $source): string
    {
        $source ??= '';
        $html = self::legacyHtml($source);

        return $html === null ? $source : self::fromHtml($html);
    }

    public static function html(?string $source): string
    {
        if (trim($source ?? '') === '') {
            return '';
        }

        return ThemeOutput::markdown(self::markdown($source), tables: true);
    }

    public static function fromHtml(string $html): string
    {
        $converter = new HtmlConverter(['header_style' => 'atx', 'strip_tags' => true, 'strip_placeholder_links' => true]);
        $converter->getEnvironment()->addConverter(new TableConverter);

        return $converter->convert(ThemeOutput::html($html));
    }

    private static function legacyHtml(string $source): ?string
    {
        // Keep authored Markdown source intact, including examples containing HTML.
        if (preg_match('/^\s*(?:```|~~~|#{1,6}\s|[-*+]\s|\d+\.\s)/u', $source)) {
            return null;
        }
        $original = $source;
        for ($i = 0; $i < 2 && preg_match('/&(?:amp;)?(?:lt|#60|#x3c);\/?[a-z]/i', $source); $i++) {
            $source = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (! preg_match('~</?(?:p|br|div|span|b|strong|i|em|u|ol|ul|li|table|h[1-6]|hr|font|center|script|img|a|pre|blockquote)\b[^>]*>~i', $source)) {
            return null;
        }
        // An introductory paragraph can precede a literal HTML example. Parse before decoding entities.
        if (preg_match('/`|~~~|^(?: {4}|\t)/m', $original)) {
            $parser = new MarkdownParser((new CommonMarkConverter(['max_nesting_level' => 30]))->getEnvironment());
            foreach ($parser->parse($original)->iterator() as $node) {
                if ($node instanceof Code || $node instanceof FencedCode || $node instanceof IndentedCode) {
                    return null;
                }
            }
        }
        // Old cart templates supplied the outer list. Purifying orphan items loses their boundaries.
        if (preg_match('~<li\b~i', $source) && ! preg_match('~<[ou]l\b~i', $source)) {
            return '<ul>'.$source.'</ul>';
        }

        return $source;
    }
}
