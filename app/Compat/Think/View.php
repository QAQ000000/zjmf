<?php

namespace think;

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
        $merged = array_merge($this->data, $vars);
        $tplFile = $this->resolveTemplatePath($template);
        if ($tplFile !== null) {
            $options = array_merge($this->config, $config);
            $autoInclude = $options['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE);
            return $this->renderThinkTemplate($tplFile, $merged, autoInclude: (bool) $autoInclude);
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
        if (is_file($template)) {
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

        $dirs = [];
        if (defined('VIEW_TEMPLATE_DIRECTORY')) {
            $dirs[] = public_path('themes/' . VIEW_TEMPLATE_DIRECTORY . '/' . $theme);
            $dirs[] = public_path('themes/' . VIEW_TEMPLATE_DIRECTORY . '/default');
        }
        foreach (['clientarea', 'cart', 'web'] as $area) {
            $dirs[] = public_path("themes/{$area}/{$theme}");
            $dirs[] = public_path("themes/{$area}/default");
        }
        if (!empty($this->config['view_path'])) {
            array_unshift($dirs, rtrim($this->config['view_path'], '/'));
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

    protected function renderThinkTemplate(string $filePath, array $vars, int $depth = 0, array $includeAttrs = [], bool $autoInclude = false): string
    {
        if ($depth > 10 || !is_file($filePath)) {
            return '';
        }
        $raw = file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            return '';
        }

        $layoutVersion = '';
        if ($autoInclude && $depth === 0 && !in_array(pathinfo($filePath, PATHINFO_FILENAME), ['header', 'footer'], true)) {
            $parts = ['header' => '', 'footer' => ''];
            foreach ($parts as $name => $_) {
                // Explicit includes own their layout; nested partials never add one.
                if (preg_match('/\{\s*include\s+file\s*=\s*["\'](?:[^"\']*\/)?' . $name . '(?:\.(?:tpl|html))?["\']/i', $raw)) {
                    continue;
                }
                $suffix = defined('VIEW_TEMPLATE_SUFFIX') ? VIEW_TEMPLATE_SUFFIX : 'tpl';
                $path = dirname($filePath) . '/' . $name . '.' . $suffix;
                if (!is_file($path)) {
                    $path = $this->resolveTemplatePath($name);
                }
                if ($path !== null && is_file($path)) {
                    $parts[$name] = file_get_contents($path);
                    $layoutVersion .= '|' . $path . '|' . filemtime($path);
                }
            }
            $raw = $parts['header'] . $raw . $parts['footer'];
        }

        $cacheDir = storage_path('framework/views');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        $compiledPath = $cacheDir . '/tp_' . md5('v8|' . $filePath . '|' . filemtime($filePath) . $layoutVersion) . '.php';
        if (!is_file($compiledPath)) {
            file_put_contents($compiledPath, $this->compileThinkTags($raw));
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
        $__render = static function (string $__path, array $__data, callable $__include, array $__includeAttrs): string {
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

        $output = $__render($compiledPath, $__vars, $__include, $includeAttrs);
        $replacements = [];
        foreach ($includeAttrs as $key => $value) {
            $replacements['[' . $key . ']'] = (string) $value;
        }
        return strtr($output, $replacements);
    }

    protected function compileThinkTags(string $tpl): string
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
        $tpl = preg_replace('/\{php\}(.*?)\{\/php\}/is', '<?php $1 ?>', $tpl);

        $convertExpr = static function (string $expr): string {
            return preg_replace_callback('/\$([a-zA-Z_][a-zA-Z0-9_]*)((?:\.[a-zA-Z0-9_]+)+)/', function ($m) use ($expr) {
                $parts = explode('.', ltrim($m[2][0], '.'));
                $access = '$' . $m[1][0];
                foreach ($parts as $p) {
                    $access .= "['" . $p . "']";
                }
                $before = substr($expr, 0, $m[0][1]);
                if (preg_match('/\b(?:isset|empty|unset)\s*\([^)]*$/i', $before)) {
                    return $access;
                }
                return '(' . $access . ' ?? null)';
            }, $expr, -1, $count, PREG_OFFSET_CAPTURE);
        };

        $condition = static function (string $expr) use ($convertExpr): string {
            $expr = rtrim(trim($expr), '/');
            if (preg_match('/^condition\s*=\s*(["\'])(.*)\1$/s', $expr, $match)) {
                $expr = $match[2];
            }
            // Legacy include attributes also occur in expressions, e.g. [positon]=='top'.
            $expr = preg_replace_callback('/(["\'])\[([a-zA-Z_]\w*)\]\1|\[([a-zA-Z_]\w*)\]/', static function ($match) {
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

        // {foreach $list as $k=>$v} or {foreach name="list" item="v" key="k"}
        $tpl = preg_replace_callback('/\{foreach\b\s*([^}]+)\}/is', function ($m) use ($convertExpr) {
            $inner = trim($m[1]);
            if (preg_match('/name\s*=\s*["\']([^"\']+)["\']/', $inner, $nm)) {
                $arr = '$' . ltrim($nm[1], '$');
                $item = preg_match('/item\s*=\s*["\']([^"\']+)["\']/', $inner, $im) ? '$' . ltrim($im[1], '$') : '$vo';
                $key = preg_match('/key\s*=\s*["\']([^"\']+)["\']/', $inner, $km) ? '$' . ltrim($km[1], '$') . ' => ' : '';
                return "<?php foreach((array)({$arr} ?? []) as {$key}{$item}): ?>";
            }
            $inner = preg_replace('/^:/', '', $inner);
            if (substr_count($inner, ')') > substr_count($inner, '(') && str_ends_with($inner, ')')) {
                $inner = substr($inner, 0, -1);
            }
            return '<?php foreach(' . $convertExpr($inner) . '): ?>';
        }, $tpl);
        $tpl = preg_replace('/\{\/foreach\}/is', '<?php endforeach; ?>', $tpl);

        // {volist name="..." id="..."}
        $tpl = preg_replace_callback('/\{volist\s+([^}]+)\}/is', function ($m) {
            $inner = $m[1];
            $name = preg_match('/name\s*=\s*["\']([^"\']+)["\']/', $inner, $nm) ? '$' . ltrim($nm[1], '$') : '[]';
            $id = preg_match('/id\s*=\s*["\']([^"\']+)["\']/', $inner, $im) ? '$' . ltrim($im[1], '$') : '$vo';
            $key = preg_match('/key\s*=\s*["\']([^"\']+)["\']/', $inner, $km) ? '$' . ltrim($km[1], '$') : '$key';
            return "<?php foreach((array)({$name} ?? []) as {$key} => {$id}): ?>";
        }, $tpl);
        $tpl = preg_replace('/\{\/volist\}/is', '<?php endforeach; ?>', $tpl);

        // {:func(...)}
        $tpl = preg_replace_callback('/\{:([^}]+)\}/', fn ($m) => '<?= ' . $convertExpr($m[1]) . ' ?>', $tpl);

        // Avatar initials and masked phone numbers in the clientarea templates.
        $tpl = preg_replace_callback('/\{(\$[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z0-9_]+)*)\|substr=(-?\d+)(?:,(-?\d+))?(\|upper)?\}/', function ($m) use ($convertExpr) {
            $expr = 'substr((string)(' . $convertExpr($m[1]) . '), ' . $m[2];
            if (isset($m[3]) && $m[3] !== '') {
                $expr .= ', ' . $m[3];
            }
            $expr .= ')';
            if (!empty($m[4])) {
                $expr = 'strtoupper(' . $expr . ')';
            }
            return '<?= ' . $expr . ' ?>';
        }, $tpl);

        // {$var} and {$var.key}
        $tpl = preg_replace_callback('/\{(\$[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z0-9_]+)*)(?:\|raw)?\}/', function ($m) use ($convertExpr) {
            $expr = $convertExpr($m[1]);
            return '<?= ' . $expr . ' ?? "" ?>';
        }, $tpl);

        foreach ($literals as $k => $v) {
            $tpl = str_replace($k, $v, $tpl);
        }

        return $tpl;
    }
}
