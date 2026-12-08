<?php

namespace Tests\Feature;

use App\Support\ThinkQuery\Identifiers;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

final class ThinkQueryCallsiteContractTest extends TestCase
{
    public function test_application_literal_fields_and_conditions_use_the_explicit_sql_contract(): void
    {
        $root = dirname(__DIR__, 2).'/app';
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;
        $problems = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() !== 'php') continue;
            foreach ($finder->findInstanceOf($parser->parse(file_get_contents($file->getPathname())), Node\Expr\MethodCall::class) as $call) {
                if (!$call->name instanceof Node\Identifier || !$call->args || !$call->args[0] instanceof Node\Arg) continue;
                $method = $call->name->toString();
                $argument = $call->args[0]->value;
                if (!in_array($method, ['where', 'field', 'value', 'column'])) continue;
                if ($method === 'where' && count($call->args) === 1
                    && ($argument instanceof Node\Scalar\InterpolatedString || $argument instanceof Node\Expr\BinaryOp\Concat)) {
                    $problems[] = $file->getPathname().':'.$call->getStartLine().' Use structured conditions or whereRaw() with bindings.';
                }
                if (!$argument instanceof Node\Scalar\String_) continue;
                $value = $argument->value;
                try {
                    if ($method === 'where' && count($call->args) === 1 && trim($value) !== '') {
                        throw new \InvalidArgumentException('Use whereRaw() for a SQL condition.');
                    }
                    if ($method === 'where' && count($call->args) > 1 && trim($value) !== '') {
                        foreach (explode('|', $value) as $column) Identifiers::column($column);
                    }
                    if ($method === 'field' && trim($value) !== '') {
                        foreach (explode(',', $value) as $column) Identifiers::projection($column);
                    }
                    if (in_array($method, ['value', 'column'])) {
                        foreach (explode(',', $value) as $column) Identifiers::column($column);
                    }
                } catch (\InvalidArgumentException $error) {
                    $problems[] = $file->getPathname().':'.$call->getStartLine().' '.$method.' '.$error->getMessage();
                }
            }
        }
        $this->assertSame([], $problems, implode("\n", $problems));
    }
}
