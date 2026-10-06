<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\AstValueComparator;
use Bugo\SCSS\Values\AstValueTransformer;
use Bugo\SCSS\Values\AstValueType;
use Bugo\SCSS\Values\ValueFactory;
use Tests\Support\RuntimeFactory;

describe('Runtime function values', function () {
    it('copies syntax positions and arguments while preserving computed color metadata', function () {
        $dynamicName = new StringNode('#{$name}');
        $syntax      = new FunctionNode('hsl', [new NumberNode(200)], 3, true, 2, $dynamicName);
        $value       = new ColorFunctionValue($syntax, 'hwb', [0.2, 0.4, 0.6]);
        $copy        = $value->withLine(9);
        $mapped      = AstValueTransformer::map($copy, static fn(AstNode $node): AstNode => $node instanceof NumberNode
            ? new NumberNode($node->value + 1)
            : $node);

        expect($mapped)->toBeInstanceOf(ColorFunctionValue::class);

        /** @var ColorFunctionValue $mapped */
        expect($mapped)->not->toBe($value)
            ->and($mapped->line)->toBe(9)
            ->and($value->line)->toBe(3)
            ->and($mapped->modernSyntax)->toBeTrue()
            ->and($mapped->parenthesized)->toBe(2)
            ->and($mapped->dynamicName)->toBe($dynamicName)
            ->and($mapped->originColorSpace)->toBe('hwb')
            ->and($mapped->originSrgbChannels)->toBe([0.2, 0.4, 0.6])
            ->and($mapped->arguments[0]->value)->toBe(201)
            ->and($value->arguments[0]->value)->toBe(200)
            ->and(AstValueType::fromNode($mapped))->toBe(AstValueType::Color)
            ->and(AstValueComparator::equals($value, $copy))->toBeTrue()
            ->and((new ValueFactory())->fromAst($value)->toCss())->toBe('hsl(200)');
    });

    it('keeps a resolved css value when arguments are copied and its name is later redefined', function () {
        $env   = new Environment();
        $scope = $env->getCurrentScope();
        $scope->setFunction('custom', new CallableDefinition([], [new ReturnNode(new NumberNode(99))], $scope, 1));

        $value = new ResolvedCssFunction('custom', [new NumberNode(2)], parenthesized: 1);
        $copy  = AstValueTransformer::map($value, static fn(AstNode $node): AstNode => $node);
        $scope->setVariable('saved', $copy);

        $result = RuntimeFactory::createRuntime()->evaluation()->evaluateValue(new VariableReferenceNode('saved'), $env);

        expect($copy)->toBeInstanceOf(ResolvedCssFunction::class)
            ->and($copy)->not->toBe($value)
            ->and($result)->toBe($copy)
            ->and((new ValueFactory())->fromAst($result)->toCss())->toBe('custom(2)');
    });

    it('resolves a deferred reference from its captured scope', function () {
        $scope = new Scope();
        $scope->setFunction('saved', new CallableDefinition([], [new ReturnNode(new NumberNode(7))], $scope, 1));

        $invocation = new FunctionInvocation(new FunctionReference('saved', capturedScope: $scope), []);
        $result     = RuntimeFactory::createRuntime()->evaluation()->evaluateValue($invocation, new Environment());

        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(7);
    });

    it('formats a function reference through its display value', function () {
        $reference = new FunctionReference('index', 'string');
        $formatter = RuntimeFactory::createRuntime()->render();

        expect($formatter->format($reference, new Environment()))->toBe('get-function("index")');
    });

    it('falls back to a qualified css call for a reference without a definition', function () {
        $invocation = new FunctionInvocation(new FunctionReference('unknown', 'tools'), [new NumberNode(2)]);
        $result     = RuntimeFactory::createRuntime()->evaluation()->evaluateValue($invocation, new Environment());

        expect($result)->toBeInstanceOf(ResolvedCssFunction::class)
            ->and((new ValueFactory())->fromAst($result)->toCss())->toBe('unknown(2)');
    });

    it('invokes a locked definition before looking up a builtin with the same name', function () {
        $env        = new Environment();
        $scope      = $env->getCurrentScope();
        $definition = new CallableDefinition([], [new ReturnNode(new NumberNode(101))], $scope, 1);
        $reference  = new FunctionReference('length', lockedDefinition: $definition);
        $context    = new BuiltinCallContext($env, new FunctionRegistry(), callLine: 14);
        $invocation = (new SassMetaModule())->call('call', [$reference], [], $context);

        expect($invocation)->toBeInstanceOf(FunctionInvocation::class)
            ->and($invocation->line)->toBe(14);

        $result = RuntimeFactory::createRuntime()->evaluation()->evaluateValue($invocation, $env);

        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(101);
    });
});
