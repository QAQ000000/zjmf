<?php

declare(strict_types=1);

const APP_METHOD_LINE_LIMIT = 100;
const APP_METHOD_SAMPLE_LIMIT = 5;

/** @return list<array{path: string, line: int, name: string, lines: int}> */
function appLongMethods(string $path, string $contents): array
{
    $tokens = PhpToken::tokenize($contents);
    $declarations = [];
    $scopes = [];
    $namespace = '';
    $methods = [];
    $previous = null;
    foreach ($tokens as $index => $token) {
        if ($token->isIgnorable()) {
            continue;
        }
        if ($token->is(T_NAMESPACE)) {
            $next = appMethodNextToken($tokens, $index + 1);
            $name = $tokens[$next] ?? null;
            $terminator = $name?->id === ord('{') ? $next : appMethodNextToken($tokens, $next + 1);
            $end = $tokens[$terminator]->id ?? null;
            if ($name?->is([T_STRING, T_NAME_QUALIFIED]) && in_array($end, [ord(';'), ord('{')], true)) {
                $namespace = $name->text;
            } elseif ($name?->id === ord('{')) {
                $namespace = '';
            }
            if ($end === ord('{')) {
                $declarations[$terminator] ??= ['namespace' => true];
            }
        } elseif ($token->is([T_CLASS, T_TRAIT, T_ENUM, T_INTERFACE]) && !$previous?->is(T_DOUBLE_COLON)) {
            $next = $tokens[appMethodNextToken($tokens, $index + 1)] ?? null;
            $name = $next?->is(T_STRING) ? $next->text : 'class@'.$token->line;
            $brace = appMethodDeclarationBrace($tokens, $index + 1);
            if ($brace !== null) {
                $declarations[$brace] ??= ['class' => ($namespace === '' ? '' : $namespace.'\\').$name];
            }
        } elseif ($token->is(T_FUNCTION) && isset($scopes[array_key_last($scopes)]['class'])) {
            $next = appMethodNextToken($tokens, $index + 1);
            if (($tokens[$next] ?? null)?->text === '&') {
                $next = appMethodNextToken($tokens, $next + 1);
            }
            // Contextual keywords are valid method names. A closure starts directly with '('.
            if (isset($tokens[$next]) && ($tokens[appMethodNextToken($tokens, $next + 1)] ?? null)?->id === ord('(')) {
                $brace = appMethodDeclarationBrace($tokens, $next + 1);
                if ($brace !== null) {
                    $line = $token->line;
                    for ($prior = $index - 1; $prior >= 0; $prior--) {
                        if ($tokens[$prior]->isIgnorable()) {
                            continue;
                        }
                        if (!$tokens[$prior]->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT])) {
                            break;
                        }
                        $line = $tokens[$prior]->line;
                    }
                    $declarations[$brace] = ['method' => $scopes[array_key_last($scopes)]['class'].'::'.$tokens[$next]->text, 'line' => $line];
                }
            }
        } elseif ($token->is([ord('{'), T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
            $scopes[] = $declarations[$index] ?? [];
            unset($declarations[$index]);
        } elseif ($token->id === ord('}')) {
            $scope = array_pop($scopes);
            if (isset($scope['namespace'])) {
                $namespace = '';
            }
            if (isset($scope['method']) && ($lines = $token->line - $scope['line'] + 1) > APP_METHOD_LINE_LIMIT) {
                $methods[] = ['path' => $path, 'line' => $scope['line'], 'name' => $scope['method'], 'lines' => $lines];
            }
        }
        $previous = $token;
    }

    return $methods;
}

/** Find the body opener, skipping parameters, attributes and anonymous class arguments. */
function appMethodDeclarationBrace(array $tokens, int $start): ?int
{
    $depth = 0;
    for ($i = $start, $count = count($tokens); $i < $count; $i++) {
        $token = $tokens[$i];
        if ($depth === 0 && $token->is([ord('{'), ord(';')])) {
            return $token->id === ord('{') ? $i : null;
        }
        if ($token->is([ord('('), ord('['), T_ATTRIBUTE])) {
            $depth++;
        } elseif ($token->is([ord(')'), ord(']')])) {
            $depth--;
        }
    }

    return null;
}

function appMethodNextToken(array $tokens, int $index): int
{
    while (isset($tokens[$index]) && $tokens[$index]->isIgnorable()) {
        $index++;
    }

    return $index;
}

function appMethodSummary(array $methods, bool $all): string
{
    usort($methods, static fn (array $a, array $b): int =>
        [$b['lines'], $a['path'], $a['line'], $a['name']] <=> [$a['lines'], $b['path'], $b['line'], $b['name']]);
    $shown = $all ? $methods : array_slice($methods, 0, APP_METHOD_SAMPLE_LIMIT);
    $summary = 'Long PHP methods: '.count($methods).' over '.APP_METHOD_LINE_LIMIT.' lines (showing '.count($shown).").\n";
    foreach ($shown as $method) {
        $summary .= "{$method['path']}:{$method['line']} {$method['name']}: {$method['lines']} lines\n";
    }

    return $summary;
}
