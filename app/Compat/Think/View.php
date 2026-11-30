<?php

namespace think;

use App\Services\Theme\QruserAssets;
use App\Services\Theme\ThemeSelection;

class View
{
    protected array $data = [];
    protected array $config = [];

    public static function init(string|array $engine = [], array $config = []): static
    {
        $instance = new static();
        $instance->config = is_array($engine) ? $engine : array_merge(['type' => $engine], $config);
        return $instance;
    }

    public function config(string|array $name, mixed $value = null): mixed
    {
        if (is_array($name)) {
            $this->config = array_merge($this->config, $name);
            return $this;
        }
        if ($value === null) {
            return $this->config[$name] ?? null;
        }
        $this->config[$name] = $value;
        return $this;
    }

    public function engine(string|array $config = []): static
    {
        $this->config = array_merge($this->config, is_array($config) ? $config : ['type' => $config]);
        return $this;
    }

    public function assign(string|array $name, mixed $value = ''): static
    {
        if (is_array($name)) {
            $this->data = array_merge($this->data, $name);
        } else {
            $this->data[$name] = $value;
        }
        return $this;
    }

    public function fetch(string $template = '', array $vars = [], array $config = []): string
    {
        return $this->fetchTemplate($template, $vars, $config);
    }

    public function fetchWithCompiledBody(string $template, array $vars, array $config, string $bodyPath): string
    {
        return $this->fetchTemplate($template, $vars, $config, $bodyPath);
    }

    private function fetchTemplate(string $template, array $vars, array $config, ?string $bodyPath = null): string
    {
        $merged = array_merge($this->data, $vars);
        $request = request();
        $merged['Think'] = [
            'get' => $request->query(),
            'post' => $request->post(),
            'request' => (new Request($request))->param(),
        ];
        $tplFile = $this->resolveTemplatePath($template);
        if ($tplFile !== null) {
            $options = array_merge($this->config, $config);
            $autoInclude = (bool) ($options['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE));
            $layout = $autoInclude && empty($options['view_path']) ? $this->cartClientareaLayout($tplFile) : null;
            $view = $this;
            if ($layout !== null) {
                $view = clone $this;
                $view->config['view_path'] = $layout;
            }
            $html = $bodyPath === null
                ? $view->renderThinkTemplate($tplFile, $merged, autoInclude: $autoInclude)
                : $view->renderTemplate($tplFile, $merged, 0, [], $autoInclude, $bodyPath);
            $clientareaRoot = public_path('themes/clientarea').'/';
            $bodyThemes = str_starts_with($tplFile, $clientareaRoot)
                ? ThemeSelection::clientareaThemes(explode('/', substr($tplFile, strlen($clientareaRoot)), 2)[0])
                : [];
            if ($layout === public_path(QruserAssets::ROOT) || in_array('QRuser', $bodyThemes, true)) {
                $html = QruserAssets::relocateDefaultUrls($html);
            }
            if (!$request->hasSession() || !preg_match('/<head(?:\s[^>]*)?>/i', $html, $head, PREG_OFFSET_CAPTURE)) {
                return $html;
            }

            [$tag, $offset] = $head[0];
            $token = e($request->session()->token());
            $csrf = '<meta name="csrf-token" content="'.$token.'"><script src="/browser-csrf.js"></script>';
            return substr_replace($html, $csrf, $offset + strlen($tag), 0);
        }
        if ($template !== '' && view()->exists($template)) {
            return view($template, $merged)->render();
        }
        return '';
    }

    protected function resolveTemplatePath(string $template): ?string
    {
        if ($template === '') {
            return null;
        }
        // TP5 resolves extensionless names such as /contract inside the theme.
        // Only explicit filenames should be probed before resolving that name.
        if (pathinfo($template, PATHINFO_EXTENSION) !== '' && is_file($template)) {
            return $template;
        }

        $tplClean = ltrim(str_replace('\\', '/', $template), '/');
        $suffix = defined('VIEW_TEMPLATE_SUFFIX') ? VIEW_TEMPLATE_SUFFIX : 'tpl';
        $hasExt = str_contains(basename($tplClean), '.');
        $candidates = [];

        $theme = 'default';
        if (defined('VIEW_TEMPLATE_SETTING_NAME') && function_exists('configuration')) {
            $theme = configuration(VIEW_TEMPLATE_SETTING_NAME) ?: $theme;
        } elseif (defined('VIEW_TEMPLATE_DEFAULT')) {
            $theme = VIEW_TEMPLATE_DEFAULT;
        }

        $areas = ['clientarea', 'cart', 'web'];
        if (defined('VIEW_TEMPLATE_DIRECTORY')) {
            array_unshift($areas, VIEW_TEMPLATE_DIRECTORY);
        }
        $dirs = [];
        foreach (array_unique($areas) as $area) {
            $areaTheme = !defined('VIEW_TEMPLATE_DIRECTORY') || $area === VIEW_TEMPLATE_DIRECTORY
                ? ThemeSelection::resolve($area, $theme)
                : $theme;
            $themes = $area === 'clientarea' ? ThemeSelection::clientareaThemes($areaTheme) : [$areaTheme];
            foreach ($themes as $candidate) {
                $dirs[] = public_path("themes/{$area}/{$candidate}");
            }
            $dirs[] = public_path("themes/{$area}/default");
        }
        if (!empty($this->config['view_path'])) {
            array_unshift($dirs, rtrim($this->config['view_path'], '/'));
        }
        // TP5 cart includes can qualify a template from the shared themes root.
        if (preg_match('#^cart/[^/]+/#', $tplClean)) {
            array_unshift($dirs, public_path('themes'));
        }

        foreach (array_unique($dirs) as $dir) {
            if ($hasExt) {
                $candidates[] = $dir . '/' . $tplClean;
            } else {
                $candidates[] = $dir . '/' . $tplClean . '.' . $suffix;
                $candidates[] = $dir . '/' . $tplClean . '.html';
            }
        }

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    private function cartClientareaLayout(string $filePath): ?string
    {
        if (!str_starts_with($filePath, public_path('themes/cart/qrccart').'/')
            || ($this->resolveLayoutPart('header', $filePath) !== null && $this->resolveLayoutPart('footer', $filePath) !== null)) {
            return null;
        }

        // The cart template name stays scoped to the cart while the installed clientarea owns its shell and includes.
        $configuredTheme = ThemeSelection::resolve('clientarea', configuration('clientarea_default_themes'));
        $themes = ThemeSelection::clientareaThemes($configuredTheme);
        $suffix = defined('VIEW_TEMPLATE_SUFFIX') ? VIEW_TEMPLATE_SUFFIX : 'tpl';
        foreach (array_unique([...$themes, 'QRuser']) as $theme) {
            $path = public_path('themes/clientarea/'.$theme);
            if (is_file($path.'/header.'.$suffix) && is_file($path.'/footer.'.$suffix)) {
                return $path;
            }
        }

        return null;
    }

    private function resolveLayoutPart(string $name, string $filePath): ?string
    {
        $suffix = defined('VIEW_TEMPLATE_SUFFIX') ? VIEW_TEMPLATE_SUFFIX : 'tpl';
        $path = dirname($filePath).'/'.$name.'.'.$suffix;

        return is_file($path) ? $path : $this->resolveTemplatePath($name);
    }

    protected function renderThinkTemplate(string $filePath, array $vars, int $depth = 0, array $includeAttrs = [], bool $autoInclude = false): string
    {
        return $this->renderTemplate($filePath, $vars, $depth, $includeAttrs, $autoInclude, null);
    }

    private function renderTemplate(string $filePath, array $vars, int $depth, array $includeAttrs, bool $autoInclude, ?string $bodyPath): string
    {
        if ($depth > 10 || !is_file($filePath)) {
            return '';
        }
        $raw = file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            return '';
        }

        $layoutVersion = '';
        $parts = ['header' => '', 'footer' => ''];
        if ($autoInclude && $depth === 0 && !in_array(pathinfo($filePath, PATHINFO_FILENAME), ['header', 'footer'], true)) {
            foreach ($parts as $name => $_) {
                // Explicit includes own their layout; nested partials never add one.
                if (preg_match('/\{\s*include\s+file\s*=\s*["\'](?:[^"\']*\/)?' . $name . '(?:\.(?:tpl|html))?["\']/i', $raw)) {
                    continue;
                }
                $path = $this->resolveLayoutPart($name, $filePath);
                if ($path !== null && is_file($path)) {
                    $parts[$name] = file_get_contents($path);
                    $layoutVersion .= '|' . $path . '|' . filemtime($path);
                }
            }
        }

        $bodyLeadingLineBreak = '';
        if ($bodyPath !== null) {
            // A closing PHP tag in the inherited header consumes the first page line break.
            preg_match('/\A(?:\r\n|\r|\n)/', $raw, $leading);
            $bodyLeadingLineBreak = $leading[0] ?? '';
            $raw = $bodyLeadingLineBreak . <<<'TPL'
{php}
ob_start();
try {
    include $__bladeBodyPath;
    $__bladeBody = ob_get_contents();
} finally {
    ob_end_clean();
}
echo \App\Services\Theme\BladeRenderer::stripBodyPrefix($__bladeBody, $__bladeBodyLeadingLineBreak);
{/php}
TPL;
            // The wrapper closing tag consumes its own line break before the footer.
            $raw .= "\n";
            $layoutVersion .= '|blade-body';
        }
        $raw = $parts['header'] . $raw . $parts['footer'];

        $cacheDir = storage_path('framework/views');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        $compiledPath = $cacheDir . '/tp_' . md5('v11|' . $filePath . '|' . filemtime($filePath) . $layoutVersion) . '.php';
        if (!is_file($compiledPath)) {
            file_put_contents($compiledPath, $this->compileThinkTags($raw, $filePath));
        }

        // Includes must run with this render's variables, including foreach locals.
        $__include = function (string $incName, array $vars, array $attrs) use ($filePath, $depth): string {
            $incPath = $this->resolveTemplatePath($incName);
            if ($incPath === null) {
                $rel = dirname($filePath) . '/' . ltrim($incName, '/');
                $suffix = defined('VIEW_TEMPLATE_SUFFIX') ? VIEW_TEMPLATE_SUFFIX : 'tpl';
                if (is_file($rel)) {
                    $incPath = $rel;
                } elseif (is_file($rel . '.' . $suffix)) {
                    $incPath = $rel . '.' . $suffix;
                }
            }
            if ($incPath === null) {
                return '';
            }
            $extraVars = $vars;
            $resolvedAttrs = [];
            foreach ($attrs as $key => $value) {
                $resolvedAttrs[$key] = str_starts_with($value, '$')
                    ? data_get($vars, substr($value, 1), '')
                    : $value;
                $extraVars[$key] = $resolvedAttrs[$key];
            }
            return $this->renderThinkTemplate($incPath, $extraVars, $depth + 1, $resolvedAttrs);
        };

        $__vars = $vars;
        $__render = static function (string $__path, array $__data, callable $__include, array $__includeAttrs, ?string $__bladeBodyPath, string $__bladeBodyLeadingLineBreak): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__path;
            } catch (\Throwable $exception) {
                ob_end_clean();
                throw $exception;
            }
            return (string) ob_get_clean();
        };

        $output = $__render($compiledPath, $__vars, $__include, $includeAttrs, $bodyPath, $bodyLeadingLineBreak);
        $replacements = [];
        foreach ($includeAttrs as $key => $value) {
            $replacements['[' . $key . ']'] = self::escapeText($value);
        }
        return strtr($output, $replacements);
    }

    /** Convert legacy dot paths while leaving quoted PHP strings untouched. */
    protected function convertExpression(string $expr): string
    {
        $result = '';
        $length = strlen($expr);
        for ($i = 0; $i < $length;) {
            if ($expr[$i] === '"' || $expr[$i] === "'") {
                $quote = $expr[$i];
                $start = $i++;
                while ($i < $length) {
                    if ($expr[$i] === '\\') {
                        $i += 2;
                    } elseif ($expr[$i++] === $quote) {
                        break;
                    }
                }
                $result .= substr($expr, $start, $i - $start);
                continue;
            }
            if ($expr[$i] !== '$' || !preg_match('/\G\$[A-Za-z_]\w*/A', $expr, $match, 0, $i)) {
                $result .= $expr[$i++];
                continue;
            }
            $start = $i;
            $access = $match[0];
            $i += strlen($match[0]);
            $hasPath = false;
            while ($i < $length) {
                if (preg_match('/\G\.([A-Za-z0-9_]+)/A', $expr, $part, 0, $i)) {
                    $access .= '[' . var_export($part[1], true) . ']';
                    $i += strlen($part[0]);
                    $hasPath = true;
                } elseif ($expr[$i] === '[') {
                    $indexStart = ++$i;
                    $depth = 1;
                    $quote = null;
                    while ($i < $length && $depth > 0) {
                        $char = $expr[$i];
                        if ($quote !== null) {
                            if ($char === '\\') {
                                $i += 2;
                                continue;
                            }
                            if ($char === $quote) $quote = null;
                        } elseif ($char === '"' || $char === "'") {
                            $quote = $char;
                        } elseif ($char === '[') {
                            $depth++;
                        } elseif ($char === ']') {
                            $depth--;
                        }
                        $i++;
                    }
                    $index = substr($expr, $indexStart, $i - $indexStart - 1);
                    // TP5 also accepts $row[unquoted_key].
                    $access .= '[' . (preg_match('/^[A-Za-z_]\w*$/', trim($index))
                        ? var_export(trim($index), true)
                        : $this->convertExpression($index)) . ']';
                    $hasPath = true;
                } else {
                    break;
                }
            }
            $before = substr($expr, 0, $start);
            $isSetCheck = preg_match('/\b(?:isset|empty|unset)\s*\([^)]*$/i', $before);
            $result .= $hasPath && !$isSetCheck ? '(' . $access . ' ?? null)' : $access;
        }
        return $result;
    }

    /** Split filters only at top level; || and quoted separators are PHP data. */
    protected function splitFilters(string $expr): array
    {
        $parts = [];
        $start = 0;
        $depth = 0;
        $quote = null;
        $length = strlen($expr);
        for ($i = 0; $i < $length; $i++) {
            $char = $expr[$i];
            if ($quote !== null) {
                if ($char === '\\') $i++;
                elseif ($char === $quote) $quote = null;
                continue;
            }
            if ($char === '"' || $char === "'") $quote = $char;
            elseif ($char === '(' || $char === '[') $depth++;
            elseif ($char === ')' || $char === ']') $depth--;
            elseif ($char === '|' && $depth === 0 && ($expr[$i - 1] ?? '') !== '|' && ($expr[$i + 1] ?? '') !== '|') {
                $parts[] = trim(substr($expr, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $parts[] = trim(substr($expr, $start));
        return $parts;
    }

    public static function escapeText(mixed $value): string
    {
        return htmlspecialchars(self::textValue($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function escapeAttribute(mixed $value): string
    {
        return strtr(self::escapeText($value), [
            ' ' => '&#32;', "\t" => '&#9;', "\n" => '&#10;', "\r" => '&#13;', "\f" => '&#12;', '=' => '&#61;', '`' => '&#96;',
        ]);
    }

    private static function textValue(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    public static function scriptJson(mixed $value, int $flags = 0): string
    {
        $safeFlags = ($flags & (JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
        $json = json_encode($value, $safeFlags);
        return $json === false ? 'null' : $json;
    }

    public static function scriptString(mixed $value): string
    {
        $encoded = substr(self::scriptJson(self::textValue($value)), 1, -1);
        return preg_replace_callback(
            '/\\\\(?:u[0-9a-f]{4}|.)|[^a-z0-9_]/i',
            static fn ($match) => $match[0][0] === '\\' ? $match[0] : sprintf('\\u%04x', ord($match[0])),
            $encoded,
        );
    }

    public static function safeUrl(mixed $value, bool $image = false): string
    {
        $url = trim(self::textValue($value));
        if (preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')) {
            return '';
        }
        if ($image && preg_match('~\Adata:image/(?:png|gif|jpeg|webp|x-icon);base64,[a-z0-9+/=]+\z~i', $url)) {
            return $url;
        }
        if (preg_match('/\A[a-z][a-z0-9+.-]*:/i', $url, $scheme)
            && !in_array(strtolower($scheme[0]), ['http:', 'https:', 'mailto:', 'tel:'], true)) {
            return '';
        }
        return $url;
    }

    public static function safeHtml(mixed $value): string
    {
        static $purifier;
        if ($purifier === null) {
            $config = \HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', 'p,br,div,span,b,strong,i,em,u,s,blockquote,code,pre,ol,ul,li,dl,dt,dd,h1,h2,h3,h4,h5,h6,hr,a[href|title],img[src|alt|width|height],table,thead,tbody,tfoot,tr,th[colspan|rowspan],td[colspan|rowspan]');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            $purifier = new \HTMLPurifier($config);
        }
        return $purifier->purify(self::textValue($value));
    }

    protected function compileOutputExpression(string $source, string $context = 'text'): string
    {
        $parts = $this->splitFilters($source);
        $expr = $this->convertExpression(array_shift($parts));
        if (preg_match('/\Ajson_encode\((.*)\)\z/s', trim($expr), $json)) {
            $expr = '\\think\\View::scriptJson(' . $json[1] . ')';
            $context = $context === 'text' ? 'text' : ($context === 'script' ? 'raw' : $context);
        }
        // Legacy templates use bare strings in CSS ternaries, e.g. ?none:flex.
        $expr = preg_replace_callback(<<<'REGEX'
            /"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|(?<=[?:])\s*([A-Za-z_]\w*)(?=\s*(?::|$))/s
            REGEX, static function ($match) {
                return !isset($match[1]) || in_array(strtolower($match[1]), ['true', 'false', 'null'], true) || defined($match[1])
                    ? $match[0] : var_export($match[1], true);
            }, $expr);
        $expr = '(' . $expr . ' ?? null)';
        foreach ($parts as $filter) {
            if (!preg_match('/^([A-Za-z_]\w*)(?:\s*=\s*(.*))?$/s', $filter, $match)) {
                throw new \InvalidArgumentException('Invalid template filter: ' . $filter);
            }
            $name = strtolower($match[1]);
            $args = isset($match[2]) ? $this->convertExpression($match[2]) : '';
            $argument = $name === 'substr' ? '(string)' . $expr : $expr;
            $expr = match ($name) {
                'raw' => $expr,
                'esc', 'e' => '\\think\\View::escapeText(' . $expr . ')',
                'attr' => '\\think\\View::escapeAttribute(' . $expr . ')',
                'js' => '\\think\\View::scriptString(' . $expr . ')',
                'json' => '\\think\\View::scriptJson(' . $expr . ')',
                'url', 'imageurl' => '\\think\\View::safeUrl(' . $expr . ', ' . ($name === 'imageurl' ? 'true' : 'false') . ')',
                'html' => '\\think\\View::safeHtml(' . $expr . ')',
                'upper' => 'strtoupper((string)' . $expr . ')',
                'lower', 'strtolower' => 'strtolower((string)' . $expr . ')',
                'date' => 'date(' . ($args !== '' ? $args : "'Y-m-d H:i:s'") . ', is_numeric(' . $expr . ') ? (int)' . $expr . ' : (int)strtotime((string)' . $expr . '))',
                'default' => '(' . $expr . ' !== null && ' . $expr . " !== '' ? " . $expr . ' : ' . $args . ')',
                'count' => '(is_countable(' . $expr . ') ? count(' . $expr . ') : count((array)' . $expr . '))',
                default => $match[1] . '(' . (str_contains($args, '###') ? str_replace('###', $argument, $args) : $argument . ($args !== '' ? ', ' . $args : '')) . ')',
            };
        }
        if (in_array($name ?? '', ['raw', 'esc', 'e', 'attr', 'js', 'json', 'html'], true)) {
            return $expr;
        }

        return match ($context) {
            'raw' => $expr,
            'script-string', 'handler-string' => '\\think\\View::scriptString(' . $expr . ')',
            'script-html' => '\\think\\View::scriptString(\\think\\View::escapeText(' . $expr . '))',
            'script' => '\\think\\View::scriptJson(' . $expr . ')',
            'handler' => '\\think\\View::escapeText(\\think\\View::scriptJson(' . $expr . '))',
            'attribute' => '\\think\\View::escapeAttribute(' . $expr . ')',
            'html-attribute' => '\\think\\View::escapeText(\\think\\View::escapeText(' . $expr . '))',
            'url', 'imageurl' => '\\think\\View::escapeText(\\think\\View::safeUrl(' . $expr . ', ' . ($context === 'imageurl' ? 'true' : 'false') . '))',
            default => '\\think\\View::escapeText(' . $expr . ')',
        };
    }

    private function compileInterpolations(string $tpl, string $filePath): string
    {
        // Hide Think expressions while inspecting the surrounding HTML and JavaScript.
        // Quotes in the PHP expressions belong to the template syntax.
        $outputs = [];
        $tpl = preg_replace_callback('/\{(\$[A-Za-z_][^{}]*|:[^{}]+)\}/', static function ($match) use (&$outputs) {
            $token = '__TP_OUTPUT_' . count($outputs) . '__';
            $outputs[$token] = ltrim($match[1], ':');
            return $token;
        }, $tpl);
        $blocks = [];
        $tpl = preg_replace_callback('/<\?(?:php\b|=).*?\?>/s', static function ($match) use (&$blocks) {
            $token = '__TP_PHP_' . count($blocks) . '__';
            $blocks[$token] = $match[0];
            return $token;
        }, $tpl);

        $contexts = [];
        preg_match_all(<<<'REGEX'
            ~<script\b(?:"[^"]*"|'[^']*'|[^"'<>])*+>(.*?)</script\s*>~is
            REGEX, $tpl, $scripts);
        foreach ($scripts[1] as $script) {
            $this->findScriptInterpolations($script, 'script', $contexts);
        }

        preg_match_all(<<<'REGEX'
            ~<[a-z][a-z0-9-]*\b(?:"[^"]*"|'[^']*'|[^"'<>])*+>~is
            REGEX, $tpl, $tags);
        foreach ($tags[0] as $tag) {
            preg_match_all(<<<'REGEX'
                ~\s([a-z][\w:-]*)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+))~i
                REGEX, $tag, $attributes, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            foreach ($attributes as [, $name, $doubleQuoted, $singleQuoted, $unquoted]) {
                $name = strtolower($name);
                $value = $doubleQuoted ?? $singleQuoted ?? $unquoted;
                if (str_starts_with($name, 'on') || ($name === 'href' && preg_match('/\A\s*javascript:/i', $value))) {
                    $this->findScriptInterpolations($value, 'handler', $contexts);
                } elseif ($name === 'data-content' && (str_contains($value, '<') || preg_match('/\bdata-html\s*=\s*[\x22\x27]true[\x22\x27]/i', $tag))) {
                    preg_match_all('/__TP_OUTPUT_\d+__/', $value, $tokens);
                    foreach ($tokens[0] as $token) {
                        $contexts[$token] ??= 'html-attribute';
                    }
                } elseif (in_array($name, ['href', 'src', 'action', 'formaction', 'poster', 'xlink:href'], true)
                    && preg_match_all('/(?:\A\s*|__TP_PHP_\d+__\s*)(__TP_OUTPUT_\d+__)/', $value, $leading)) {
                    foreach ($leading[1] as $token) {
                        $contexts[$token] ??= $name === 'src' && preg_match('/\A<img\b/i', $tag) ? 'imageurl' : 'url';
                    }
                } elseif ($unquoted !== null) {
                    preg_match_all('/__TP_OUTPUT_\d+__/', $value, $tokens);
                    foreach ($tokens[0] as $token) {
                        $contexts[$token] ??= 'attribute';
                    }
                }
            }
        }

        foreach ($outputs as $token => $source) {
            $context = $contexts[$token] ?? 'text';
            if (str_ends_with($filePath, '/gateways/wx_pay/template/jsapipay.tpl') && trim($source) === '$jsapidata') {
                // The bundled gateway passes an already-encoded JSON options object.
                $source = 'json_decode((string) ($jsapidata ?? ""), true)';
            }
            if (trim($source) === '$pageInfo.pages' && preg_match('~/admin/themes/[^/]+/plugins\.tpl$~', $filePath)) {
                $context = 'raw';
            }
            $outputs[$token] = '<?= ' . $this->compileOutputExpression($source, $context) . ' ?? "" ?>';
        }

        return strtr($tpl, $outputs + $blocks);
    }

    private function findScriptInterpolations(string $script, string $context, array &$contexts): void
    {
        preg_match_all(<<<'REGEX'
            ~//[^\r\n]*|/\*.*?\*/|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`(?:\\.|[^`\\])*`~s
            REGEX, $script, $strings);
        foreach ($strings[0] as $string) {
            preg_match_all('/__TP_OUTPUT_\d+__/', $string, $tokens);
            $stringContext = str_starts_with($string, '/') ? $context : $context . '-string';
            if ($stringContext === 'script-string' && preg_match('/<[a-z][\w-]*(?:\s|>|\/)/i', $string)) {
                $stringContext = 'script-html';
            }
            foreach ($tokens[0] as $token) {
                $contexts[$token] ??= $stringContext;
            }
        }

        preg_match_all('/__TP_OUTPUT_\d+__/', $script, $tokens);
        foreach ($tokens[0] as $token) {
            $contexts[$token] ??= $context;
        }
    }

    protected function compileThinkTags(string $tpl, string $filePath = ''): string
    {
        $literals = [];
        $tpl = preg_replace_callback('/\{literal\}(.*?)\{\/literal\}/is', function ($m) use (&$literals) {
            $key = '__TP_LITERAL_' . count($literals) . '__';
            $literals[$key] = $m[1];
            return $key;
        }, $tpl);

        $tpl = preg_replace_callback('/\{\s*include\s+file\s*=\s*["\']([^"\']+)["\']([^}]*)\/?\}/is', function ($match) {
            $attrs = [];
            preg_match_all('/(\w+)\s*=\s*["\']([^"\']*)["\']/', $match[2], $matches, PREG_SET_ORDER);
            foreach ($matches as $attr) {
                $attrs[$attr[1]] = $attr[2];
            }
            return '<?= $__include(' . var_export($match[1], true) . ', get_defined_vars(), ' . var_export($attrs, true) . ') ?>';
        }, $tpl);

        $tpl = preg_replace('/\{\/\/.*?\}/', '', $tpl);
        $tpl = preg_replace_callback('/\{php\}(.*?)\{\/php\}/is', function ($m) use (&$literals) {
            $key = '__TP_LITERAL_' . count($literals) . '__';
            $literals[$key] = '<?php ' . $m[1] . ' ?>';
            return $key;
        }, $tpl);

        $convertExpr = fn (string $expr): string => $this->convertExpression($expr);

        $condition = static function (string $expr) use ($convertExpr): string {
            $expr = rtrim(trim($expr), '/');
            if (preg_match('/^condition\s*=\s*(["\'])(.*)\1$/s', $expr, $match)) {
                $expr = $match[2];
            }
            // Legacy include attributes also occur in expressions, e.g. [positon]=='top'.
            $expr = preg_replace_callback('/(["\'])\[([a-zA-Z_]\w*)\]\1|(?<![\w$\]])\[([a-zA-Z_]\w*)\]/', static function ($match) {
                $key = $match[2] !== '' ? $match[2] : $match[3];
                $fallback = $match[2] !== '' ? var_export('[' . $key . ']', true) : 'null';
                return '($__includeAttrs[' . var_export($key, true) . '] ?? ' . $fallback . ')';
            }, $expr);
            return $convertExpr(ltrim($expr, ':'));
        };
        $tpl = preg_replace_callback('/\{if\b\s*([^}]+)\}/is', fn ($m) => '<?php if(' . $condition($m[1]) . '): ?>', $tpl);
        $tpl = preg_replace_callback('/\{elseif\b\s*([^}]+)\}/is', fn ($m) => '<?php elseif(' . $condition($m[1]) . '): ?>', $tpl);
        $tpl = preg_replace('/\{else\s*\/?\}/is', '<?php else: ?>', $tpl);
        $tpl = preg_replace('/\{\/if\}/is', '<?php endif; ?>', $tpl);

        $tpl = preg_replace_callback('/\{assign\b\s+([^}]+)\}/is', function ($m) use ($convertExpr) {
            preg_match('/name\s*=\s*(["\'])(.*?)\1/s', $m[1], $name);
            preg_match('/value\s*=\s*(["\'])(.*?)\1/s', $m[1], $value);
            if (!isset($name[2], $value[2]) || !preg_match('/^[A-Za-z_]\w*$/', $name[2])) {
                throw new \InvalidArgumentException('Invalid template assignment');
            }
            $expr = str_starts_with($value[2], '$') ? $convertExpr($value[2]) : var_export($value[2], true);
            return '<?php $' . $name[2] . ' = ' . $expr . '; ?>';
        }, $tpl);

        // {foreach $list as $k=>$v} or {foreach name="list" item="v" key="k"}
        $tpl = preg_replace_callback('/\{foreach\b\s*([^}]+)\}/is', function ($m) use ($convertExpr) {
            $inner = trim($m[1]);
            if (preg_match('/name\s*=\s*["\']([^"\']+)["\']/', $inner, $nm)) {
                $arr = $convertExpr('$' . ltrim($nm[1], '$'));
                $item = preg_match('/item\s*=\s*["\']([^"\']+)["\']/', $inner, $im) ? '$' . ltrim($im[1], '$') : '$vo';
                $key = preg_match('/key\s*=\s*["\']([^"\']+)["\']/', $inner, $km) ? '$' . ltrim($km[1], '$') . ' => ' : '';
                return "<?php foreach(({$arr} ?? []) as {$key}{$item}): ?>";
            }
            $inner = preg_replace('/^:/', '', $inner);
            if (substr_count($inner, ')') > substr_count($inner, '(') && str_ends_with($inner, ')')) {
                $inner = substr($inner, 0, -1);
            }
            if (!preg_match('/^(.*?)\s+as\s+(.+)$/is', $inner, $parts)) {
                throw new \InvalidArgumentException('Invalid template foreach: ' . $inner);
            }
            return '<?php foreach((' . $convertExpr($parts[1]) . ' ?? []) as ' . $parts[2] . '): ?>';
        }, $tpl);
        $tpl = preg_replace('/\{\/foreach\}/is', '<?php endforeach; ?>', $tpl);

        // {volist name="..." id="..."}
        $tpl = preg_replace_callback('/\{volist\s+([^}]+)\}/is', function ($m) use ($convertExpr) {
            $inner = $m[1];
            $name = preg_match('/name\s*=\s*["\']([^"\']+)["\']/', $inner, $nm) ? $convertExpr('$' . ltrim($nm[1], '$')) : '[]';
            $id = preg_match('/id\s*=\s*["\']([^"\']+)["\']/', $inner, $im) ? '$' . ltrim($im[1], '$') : '$vo';
            $key = preg_match('/key\s*=\s*["\']([^"\']+)["\']/', $inner, $km) ? '$' . ltrim($km[1], '$') : '$key';
            return "<?php foreach(({$name} ?? []) as {$key} => {$id}): ?>";
        }, $tpl);
        $tpl = preg_replace('/\{\/volist\}/is', '<?php endforeach; ?>', $tpl);

        $tpl = $this->compileInterpolations($tpl, $filePath);

        foreach ($literals as $k => $v) {
            $tpl = str_replace($k, $v, $tpl);
        }

        return $tpl;
    }
}
