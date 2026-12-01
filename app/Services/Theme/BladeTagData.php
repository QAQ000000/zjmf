<?php

namespace App\Services\Theme;

/** Read literal data declarations, never execute template PHP to discover data dependencies. */
final class BladeTagData
{
    public function declarations(?string $file, string $area, string $theme, array $allowed): array
    {
        $visited = [];
        $tags = $this->read($file, $area, $theme, $visited);
        $data = [];
        foreach ($tags as $tag) {
            foreach (explode(',', $tag) as $declaration) {
                if (!preg_match('/\A\s*(\w+)(?:\[([^\]]*)\])?\s*\z/', $declaration, $match)
                    || !array_key_exists($match[1], $allowed)) {
                    continue;
                }
                $name = $match[1];
                $options = [];
                foreach (explode('|', $match[2] ?? '') as $option) {
                    if (preg_match('/\A(\w+):([^:]+)\z/', trim($option), $pair)) {
                        $options[$pair[1]][] = $pair[2];
                    }
                }
                if (in_array($name, ['firstGroups', 'secondGroups', 'product', 'productGroups'], true)) {
                    $data[$name] = array_values(array_unique(array_merge([], ...array_values($options))));
                } elseif (in_array($name, ['newsList', 'helpList'], true)) {
                    foreach (['num', 'order'] as $scalar) {
                        if (isset($options[$scalar])) {
                            $options[$scalar] = end($options[$scalar]);
                        }
                    }
                    $data[$name] = $options;
                } else {
                    $data[$name] = $allowed[$name];
                }
            }
        }
        return $data;
    }

    private function read(?string $file, string $area, string $theme, array &$visited): array
    {
        if (!$file || !is_file($file) || isset($visited[$file])) {
            return [];
        }
        $visited[$file] = true;
        $source = preg_replace('~\{\{--.*?--\}\}|<!--.*?-->~s', '', file_get_contents($file));
        preg_match_all('~(?<!@)@tagdata\(\s*([\'\"])([^\'\"]*)\1\s*\)~', $source, $tags);
        preg_match_all('~(?<!@)@(?:include|includeIf|extends)\(\s*([\'\"])([A-Za-z0-9_:./-]+)\1~', $source, $includes);
        $result = $tags[2];
        foreach ($includes[2] as $view) {
            $namespace = $area === 'web' ? 'webTheme::' : ($area === 'cart' ? 'cartTheme::' : 'theme::');
            if (str_starts_with($view, $namespace)) {
                $template = str_replace('.', '/', substr($view, strlen($namespace)));
                $owner = ThemeSelection::templateTheme($area, $theme, $template);
                $path = $owner ? ThemeSelection::bladePath($area, $owner, $template) : null;
            } else {
                $finder = app('view')->getFinder();
                $path = view()->exists($view) ? $finder->find($view) : null;
            }
            $result = array_merge($result, $this->read($path, $area, $theme, $visited));
        }
        return $result;
    }
}
