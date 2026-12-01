<?php

use App\Services\Theme\BladeRenderer;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;

require dirname(__DIR__).'/vendor/autoload.php';

final class TplToBladeConverter extends \think\View
{
    private const OUTPUT = '\\App\\Services\\Theme\\ThemeOutput';

    public function __construct(private readonly bool $cart = false)
    {
    }

    public function convert(string $source, string $file, string $root): string
    {
        $source = str_replace(
            "\$query=\$parse['query'];\n\$query = preg_replace(",
            "\$query=\$parse['query'] ?? '';\n\$query = preg_replace(",
            $source,
        );
        $normalized = preg_replace_callback('~\{(if|elseif)\b\s+([^}]+)\}~i', static function (array $tag): string {
            $expression = rtrim(trim($tag[2]), '/');
            if (preg_match('~^condition\s*=\s*(["\'])(.*)\1$~s', $expression, $condition)) {
                $expression = $condition[2];
            }
            $operators = ['eq' => '==', 'neq' => '!=', 'gt' => '>', 'egt' => '>=', 'lt' => '<', 'elt' => '<='];
            $expression = preg_replace_callback(
                <<<'REGEX'
                ~"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'(*SKIP)(*F)|(?<=\s)(eq|neq|egt|elt|gt|lt)(?=\s)~i
                REGEX,
                static fn (array $match): string => isset($match[1]) ? $operators[strtolower($match[1])] : $match[0],
                $expression,
            );
            return '{'.$tag[1].' '.$expression.'}';
        }, $source);
        $php = $this->compileThinkTags($normalized, $file);
        $tokens = PhpToken::tokenize($php, TOKEN_PARSE);
        $name = pathinfo($file, PATHINFO_FILENAME);
        $layout = fn (string $part): string => $source !== '' && !in_array($name, ['header', 'footer'], true)
            ? $this->layout($part, $source, $file, $root)
            : '';
        $blade = '';
        $usesLegacyDb = false;

        for ($index = 0; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if ($token->is(T_INLINE_HTML)) {
                $markup = $this->markup($token->text);
                if (str_starts_with($markup, '@themeAsset(') && preg_match('/[\w@]$/D', $blade)) {
                    $blade .= '<?php ?>';
                }
                $blade .= $markup;
                continue;
            }

            $php = '';
            while (isset($tokens[$index + 1]) && !$tokens[$index + 1]->is(T_CLOSE_TAG)) {
                $part = $tokens[++$index];
                if ($part->is(T_STRING) && strcasecmp($part->text, 'Db') === 0
                    && ($tokens[$index + 1] ?? null)?->is(T_DOUBLE_COLON)) {
                    $usesLegacyDb = true;
                }
                $php .= $part->text;
            }
            $close = $tokens[++$index]->text ?? '';
            if ($token->is(T_OPEN_TAG_WITH_ECHO)) {
                [$directive, $terminator] = $this->output(trim($php), substr($close, 2), $root);
            } else {
                $statement = $this->statement(trim($php));
                if ($statement === null) {
                    $blade .= $token->text.$php.$close;
                    continue;
                }
                $directive = $statement;
                $terminator = substr($close, 2);
            }

            // Blade directives need token boundaries even when TP5 tags touch literal text.
            if (($directive[0] === '@' && preg_match('/[\w@]$/D', $blade))
                || ($directive[0] === '{' && preg_match('/[{@]$/D', $blade))) {
                $blade .= '<?php ?>';
            }
            if ($terminator === '' && preg_match('/^@\w+$/D', $directive)
                && preg_match('/^\w/', $tokens[$index + 1]->text ?? '')) {
                $terminator = '<?php ?>';
            }
            $blade .= $directive.$terminator;
        }

        // This tool is offline-only. Installed Blade views are maintained by hand.
        $blade = $this->nativeExpressions($blade);
        $blade = preg_replace('~<head>~i', "<head>@include('clientarea.includes.csrf')", $blade, 1);
        if ($usesLegacyDb) {
            $blade = '<?php use App\\Support\\ThinkDbBridge as Db; ?>'.$blade;
        }
        $relative = substr($file, strlen($root) + 1);
        if (($layout('header') !== '' || $this->cart) && !str_contains($relative, '/')) {
            $blade = "@extends(\$themeLayout ?? 'clientarea.layouts.fragment')\n@section('content')\n".$blade."\n@endsection";
        }
        $prefix = '';
        if ($this->cart) {
            return $prefix.$blade;
        }

        return $prefix.preg_replace_callback(
            '~/themes/clientarea/\{\{ ([^\r\n]+?) \}\}/([A-Za-z0-9_.%/-]+)~',
            static fn (array $asset): string => '@themeAsset('.var_export($asset[2], true).", '/', ".$asset[1].')',
            $blade,
        );
    }

    private function layout(string $part, string $source, string $file, string $root): string
    {
        if (preg_match('~\{\s*include\s+file\s*=\s*["\'](?:[^"\']*/)?'.$part.'(?:\.(?:tpl|html))?["\']~i', $source)) {
            return '';
        }
        $relativeDirectory = substr(dirname($file), strlen($root) + 1);
        $relative = ($relativeDirectory !== '' ? $relativeDirectory.'/' : '').$part;
        if (!is_file($root.'/'.$relative.'.tpl')) {
            $relative = $part;
        }
        if (!is_file($root.'/'.$relative.'.tpl')) {
            return '';
        }

        $view = var_export($this->viewName($relative), true);
        // The old renderer executes the auto-included layout in the page's variable scope.
        return '@include('.$view.')';
    }

    private function markup(string $html): string
    {
        if (preg_match('~\{/?(?:layout|extend|block|switch|case|default|notempty|empty|defined|tagdata|debug)(?=\s|/?})~i', $html, $tag)) {
            throw new InvalidArgumentException('Unsupported template tag '.$tag[0]);
        }

        $html = preg_replace('~@?\{\{(?=[^{}]*\}\})~', '@{{', $html);

        $assetThemes = $this->cart ? '(cart|clientarea)/([A-Za-z0-9_-]+)' : '(clientarea)/(QRuser|default)';
        $area = $this->cart ? 'cart' : 'clientarea';
        $theme = $this->cart ? 'qrccart' : 'QRuser';
        $html = preg_replace_callback(
            '~>[^<]*themes/clientarea/default/[^<]*(?=<)(*SKIP)(*F)|((?:\.\./)+|\./|/|(?<![\w/]))themes/'.$assetThemes.'/([A-Za-z0-9_.%/-]+)~',
            function (array $asset) use ($area, $theme): string {
                $arguments = var_export($asset[4], true);
                $otherTheme = $asset[2] !== $area || $asset[3] !== $theme;
                if ($asset[1] !== '/' || $otherTheme) {
                    $arguments .= ', '.var_export($asset[1], true);
                }
                if ($otherTheme) {
                    $arguments .= ', '.var_export($asset[3], true);
                    if ($this->cart) {
                        $arguments .= ', '.var_export($asset[2], true);
                    }
                }

                return '@themeAsset('.$arguments.')';
            },
            $html,
        );

        return preg_replace('/(?<=[\w@])@themeAsset\(/', '<?php ?>@themeAsset(', $html);
    }

    private function output(string $expression, string $terminator, string $root): array
    {
        if (preg_match('~^\$__include\(\'([A-Za-z0-9_./-]+)\', get_defined_vars\(\), (array \(.*\))\)$~s', $expression, $include)) {
            $path = preg_replace('~\.tpl$~', '', ltrim($include[1], '/'));
            if ($this->cart && str_starts_with($path, 'cart/qrccart/')) {
                $path = substr($path, strlen('cart/qrccart/'));
            }
            if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $path) || !is_file($root.'/'.$path.'.tpl')) {
                throw new InvalidArgumentException('Cannot resolve included template '.$include[1]);
            }
            $view = var_export($this->viewName($path), true);
            $params = [];
            preg_match_all("~'([^']+)' => '([^']*)',~", $include[2], $attributes, PREG_SET_ORDER);
            foreach ($attributes as $attribute) {
                $value = str_starts_with($attribute[2], '$')
                    ? "data_get(get_defined_vars(), ".var_export(substr($attribute[2], 1), true).", '')"
                    : var_export($attribute[2], true);
                $params[] = var_export($attribute[1], true).' => '.$value;
            }
            return ['@include('.$view.', ['.implode(', ', $params).'])', $terminator];
        }

        // Legacy echo's close tag consumes the immediate newline. Blade echos preserve it.
        $expression = preg_replace('/\s+\?\? ""$/D', '', $expression);
        if (preg_match('~^\\\\think\\\\View::escapeText\((.*)\)$~s', $expression, $text)) {
            return ['{{ '.$text[1].' }}', ''];
        }

        return ['{!! '.$expression.' !!}', ''];
    }

    private function nativeExpressions(string $blade): string
    {
        $blade = str_replace([
            '\\think\\View::scriptString', '\\think\\View::scriptJson',
            '\\think\\View::safeUrl', '\\think\\View::escapeAttribute', '\\think\\View::escapeText',
        ], [self::OUTPUT.'::jsFragment', '\\Illuminate\\Support\\Js::encode', self::OUTPUT.'::url', self::OUTPUT.'::attribute', 'e'], $blade);
        $blade = str_replace(["$"."Think['get']", "$"."Think['post']", "$"."Think['request']"], ['$themeQuery', '$themePost', '$themeInput'], $blade);
        // Includes pass named values; fixed placeholders in old partials become escaped Blade echos.
        $blade = preg_replace_callback('~\[(name|value|url|type|id|height)\]~', static fn ($m) => '{{ $'.$m[1].' ?? '.var_export($m[0], true).' }}', $blade);
        $blade = preg_replace('~@(else|endif|endforeach)(?![A-Za-z_(])~', '@$1()', $blade);
        return str_replace('<?php ?>', "{{ '' }}", $blade);
    }

    private function viewName(string $path): string
    {
        $namespace = $this->cart ? 'cart.qrccart.' : 'clientarea.';

        return $namespace.str_replace('/', '.', $path);
    }

    private function statement(string $statement): ?string
    {
        if (preg_match('/^(if|elseif|foreach)\((.*)\):$/s', $statement, $parts)) {
            return '@'.$parts[1].'('.$parts[2].')';
        }

        return match ($statement) {
            'else:' => '@else',
            'endif;' => '@endif',
            'endforeach;' => '@endforeach',
            default => null,
        };
    }
}

$arguments = array_slice($argv, 1);
$force = false;
$cart = false;
while (in_array($arguments[0] ?? null, ['--force', '--cart'], true)) {
    $option = array_shift($arguments);
    $force = $force || $option === '--force';
    $cart = $cart || $option === '--cart';
}
if (count($arguments) < 2) {
    fwrite(STDERR, "Usage: php scripts/tpl-to-blade.php [--force] [--cart] SOURCE_DIR DEST_DIR [RELATIVE_TPL_FILES...]\n");
    exit(1);
}

[$source, $destination] = $arguments;
$root = realpath($source);
if ($root === false || !is_dir($root)) {
    fwrite(STDERR, "Source directory does not exist: $source\n");
    exit(1);
}

$selection = array_slice($arguments, 2);
if ($selection === []) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === 'tpl') {
            $selection[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
}
sort($selection);

$converter = new TplToBladeConverter($cart);
$compiler = new BladeCompiler(new Filesystem(), sys_get_temp_dir());
$compiler->directive('themeAsset', BladeRenderer::compileAsset(...));
$converted = [];
$skipped = 0;
foreach (array_unique($selection) as $relative) {
    try {
        $file = realpath($root.'/'.$relative);
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.tpl\z~', $relative)
            || $file === false || !is_file($file) || !str_starts_with($file, $root.'/')) {
            throw new InvalidArgumentException('Expected an existing theme-relative .tpl file');
        }
        $target = rtrim($destination, '/').'/'.substr($relative, 0, -4).'.blade.php';
        if (!$force && file_exists($target)) {
            $skipped++;
            continue;
        }
        $template = $converter->convert(file_get_contents($file), $file, $root);
        foreach (PhpToken::tokenize($compiler->compileString($template), TOKEN_PARSE) as $token) {
            if ($token->is(T_INLINE_HTML) && str_contains($token->text, '@themeAsset(')) {
                throw new InvalidArgumentException('Uncompiled @themeAsset directive');
            }
        }
        $converted[$target] = $template;
    } catch (Throwable $exception) {
        fwrite(STDERR, $relative.': '.$exception->getMessage()."\n");
        exit(1);
    }
}

foreach ($converted as $target => $template) {
    if ((!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) || file_put_contents($target, $template) === false) {
        fwrite(STDERR, "Cannot write $target\n");
        exit(1);
    }
    echo $target, "\n";
}
printf("Converted %d, skipped %d.\n", count($converted), $skipped);
