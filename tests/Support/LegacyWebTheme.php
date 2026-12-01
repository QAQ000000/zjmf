<?php

namespace Tests\Support;

/** Frozen website markup is only a regression oracle, never an installed theme. */
final class LegacyWebTheme extends \think\View
{
    protected function compileThinkTags(string $tpl, string $filePath = ''): string
    {
        $tpl = preg_replace('/\{tagdata\b[^}]*\}/', '', $tpl);
        // The original TP engine supported for; this test oracle supplies it explicitly.
        $tpl = preg_replace_callback('/\{for start="(\$\w+\.start)" end="(\$\w+\.num)"\}/', function ($match) {
            return '<?php for ($i = '.$this->convertExpression($match[1]).'; $i < '.$this->convertExpression($match[2]).'; $i++): ?>';
        }, $tpl);
        return parent::compileThinkTags(str_replace('{/for}', '<?php endfor; ?>', $tpl), $filePath);
    }

    public static function render(string $page, array $data): string
    {
        $root = base_path('tests/Fixtures/legacy-themes/web/zjmf');
        return (new self())->engine(['view_path' => $root])->fetch($root.'/'.$page.'.html', $data, ['autoinclude' => false]);
    }
}
