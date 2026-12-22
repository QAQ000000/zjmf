<?php

declare(strict_types=1);

/**
 * Check physical lines (including comments and blank lines) without booting Laravel.
 *
 * APP_PHP=/www/server/php/84/bin/php
 * "$APP_PHP" scripts/check-app-file-size.php
 * "$APP_PHP" scripts/check-app-file-size.php --update-baseline
 *
 * The baseline caps existing oversized files and long application methods.
 * Keep it in sync after shrinking files: updates can only lower or remove limits.
 * New oversized files and growth of existing oversized files always fail.
 */

require __DIR__.'/app-method-lines.php';

const APP_FILE_LINE_LIMIT = 600;
const APP_FILE_SOURCE_ROOTS = ['app', 'resources/admin/src', 'resources/views'];

function appFileIsSource(string $path): bool
{
    if (preg_match('~(?:^|/)(?:\.\.?|node_modules|vendor|third-party|dist)(?:/|$)|(?:^|/)vendors\~~', $path)
        || preg_match('~\.min\.[^/]+$~', $path)) {
        return false;
    }

    return (bool) preg_match('~^(?:app/.+\.php|resources/admin/src/.+\.(?:css|html|[cm]?js|json|jsx|scss|tsx?|vue)|resources/views/.+\.blade\.php)$~D', $path);
}

function appFilePhysicalLines(string $contents): int
{
    return substr_count($contents, "\n")
        + ($contents !== '' && !str_ends_with($contents, "\n") ? 1 : 0);
}

function appFileRead(string $path): string
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException("Cannot read {$path}");
    }

    return $contents;
}

try {
    $arguments = array_slice($argv, 1);
    if ($arguments === ['--help']) {
        fwrite(STDOUT, "Usage: scripts/check-app-file-size.php [--update-baseline] [--all-methods]\n");
        exit(0);
    }
    if (array_diff($arguments, ['--update-baseline', '--all-methods']) || count($arguments) !== count(array_unique($arguments))) {
        throw new InvalidArgumentException('Expected --update-baseline and/or --all-methods.');
    }

    $update = in_array('--update-baseline', $arguments, true);
    $allMethods = in_array('--all-methods', $arguments, true);
    $root = dirname(__DIR__);
    $baselinePath = __DIR__.'/app-file-size-baseline.json';
    $baseline = json_decode(appFileRead($baselinePath), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($baseline)
        || ($baseline['limit'] ?? null) !== APP_FILE_LINE_LIMIT
        || !is_string($baseline['source_commit'] ?? null)
        || !preg_match('/^[a-f0-9]{40}$/D', $baseline['source_commit'])
        || ($baseline['method_limit'] ?? null) !== APP_METHOD_LINE_LIMIT
        || !is_array($baseline['methods'] ?? null)
        || !is_array($baseline['files'] ?? null)) {
        throw new RuntimeException('Invalid app file-size baseline.');
    }

    $limits = $baseline['files'];
    foreach ($limits as $path => $limit) {
        if (!is_string($path)
            || !appFileIsSource($path)
            || !is_int($limit)
            || $limit <= APP_FILE_LINE_LIMIT) {
            throw new RuntimeException('Invalid app file-size baseline entry.');
        }
    }

    $current = $methods = [];
    foreach (APP_FILE_SOURCE_ROOTS as $source) {
        if (!is_dir($root.'/'.$source)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if ($file->isFile() && !$file->isLink() && appFileIsSource($path)) {
                $contents = appFileRead($file->getPathname());
                $current[$path] = appFilePhysicalLines($contents);
                if (str_starts_with($path, 'app/') && $current[$path] > APP_METHOD_LINE_LIMIT) {
                    array_push($methods, ...appLongMethods($path, $contents));
                }
            }
        }
    }
    ksort($current);

    $errors = [];
    $stale = [];
    $next = [];
    foreach ($current as $path => $lines) {
        if ($lines <= APP_FILE_LINE_LIMIT) {
            continue;
        }
        if (!array_key_exists($path, $limits)) {
            $errors[] = "{$path}: {$lines} lines; new files must not exceed ".APP_FILE_LINE_LIMIT.'.';
            continue;
        }
        if ($lines > $limits[$path]) {
            $errors[] = "{$path}: {$lines} lines; baseline maximum is {$limits[$path]}.";
            continue;
        }

        $next[$path] = $lines;
        if ($lines < $limits[$path]) {
            $stale[] = "{$path}: shrink baseline from {$limits[$path]} to {$lines}.";
        }
    }
    foreach ($limits as $path => $limit) {
        if (!isset($current[$path]) || $current[$path] <= APP_FILE_LINE_LIMIT) {
            $stale[] = "{$path}: remove baseline entry; file is absent or within ".APP_FILE_LINE_LIMIT.' lines.';
        }
    }

    $methodLimits = $baseline['methods'];
    $nextMethods = [];
    foreach ($methodLimits as $name => $limit) {
        if (!is_string($name) || !str_contains($name, '::') || !is_int($limit) || $limit <= APP_METHOD_LINE_LIMIT) {
            throw new RuntimeException('Invalid method-size baseline entry.');
        }
    }
    foreach ($methods as $method) {
        $name = $method['name'];
        $limit = $methodLimits[$name] ?? APP_METHOD_LINE_LIMIT;
        $lines = $method['lines'];
        if ($lines > $limit) {
            $errors[] = "{$method['path']}:{$method['line']} {$name} has {$lines} lines, maximum {$limit}.";
        }
        $nextMethods[$name] = max($lines, $nextMethods[$name] ?? 0);
    }
    ksort($nextMethods);
    foreach ($methodLimits as $name => $limit) {
        if (($nextMethods[$name] ?? 0) < $limit) {
            $stale[] = "{$name} has shrunk or been removed. Tighten its method baseline.";
        }
    }

    fwrite(STDOUT, appMethodSummary($methods, $allMethods));

    if ($errors !== []) {
        fwrite(STDERR, implode("\n", $errors)."\nBaseline was not changed.\n");
        exit(1);
    }
    if (!$update && $stale !== []) {
        fwrite(STDERR, implode("\n", $stale)."\nRun with --update-baseline to record reductions.\n");
        exit(1);
    }

    if ($update && $stale !== []) {
        $baseline['files'] = (object) $next;
        $baseline['methods'] = (object) $nextMethods;
        $encoded = json_encode($baseline, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($baselinePath, $encoded, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write app file-size baseline.');
        }
        fwrite(STDOUT, 'Updated baseline: '.count($limits).' -> '.count($next)." oversized files, ".count($nextMethods)." long methods.\n");
    }

    fwrite(STDOUT, 'Source file-size check passed: '.count($current).' files; '.count($next)
        .' existing files over '.APP_FILE_LINE_LIMIT." lines, with no growth.\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
