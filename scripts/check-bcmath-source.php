<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

require dirname(__DIR__).'/vendor/autoload.php';

const SCALE_ARGUMENT = [
    'bcadd' => 2, 'bcsub' => 2, 'bcmul' => 2, 'bcdiv' => 2, 'bccomp' => 2,
    'bcmod' => 2, 'bcdivmod' => 2, 'bcpow' => 2, 'bcpowmod' => 3, 'bcsqrt' => 1,
];

function isNullArgument(Node\Arg $argument): bool
{
    return $argument->value instanceof ConstFetch
        && strtolower($argument->value->name->toString()) === 'null';
}

function explicitScale(array $arguments, int $position): bool
{
    foreach ($arguments as $index => $argument) {
        if (($argument->name?->toString() === 'scale')
            || ($index === $position && !$argument->unpack && $argument->name === null)) {
            return !isNullArgument($argument);
        }
        if ($argument->unpack) {
            // Only a later named scale argument proves what was supplied.
            $position = -1;
        }
    }

    return false;
}

try {
    $sources = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $parser = (new ParserFactory())->createForHostVersion();
    $resolver = new NodeTraverser(new NameResolver());
    $finder = new NodeFinder();
    $printer = new Standard();
    $results = [];

    foreach ($sources as $path => $source) {
        $results[$path] = [];
        if (!preg_match('/\bbc(?:add|sub|mul|div(?:mod)?|comp|mod|pow(?:mod)?|sqrt|scale)\b/i', $source)) {
            continue;
        }

        $nodes = $resolver->traverse($parser->parse($source) ?? []);
        foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
            if (!$call->name instanceof Node\Name || $call->name->isRelative() || $call->isFirstClassCallable()) {
                continue;
            }
            $name = strtolower($call->name->toString());
            $arguments = $call->getArgs();
            $message = match (true) {
                $name === 'bcscale' && $arguments !== []
                    && (count($arguments) !== 1 || !isNullArgument($arguments[0])) => 'Do not change the default BCMath scale.',
                isset(SCALE_ARGUMENT[$name]) && !explicitScale($arguments, SCALE_ARGUMENT[$name]) => 'Pass an explicit, non-null BCMath scale.',
                default => null,
            };
            if ($message !== null) {
                $results[$path][] = [
                    'key' => $name === 'bcscale' ? null : hash('sha256', $printer->prettyPrintExpr($call)),
                    'line' => $call->getStartLine(), 'message' => $message,
                ];
            }
        }
    }

    echo json_encode((object) $results, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, ($path ?? 'BCMath').' - '.$error->getMessage()."\n");
    exit(1);
}
