<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\AstValueClassifier;
use Bugo\SCSS\Values\AstValueComparator;
use Bugo\SCSS\Values\AstValueTransformer;
use Bugo\SCSS\Values\SassValueType;
use Bugo\SCSS\Values\ValueFactory;
use Tests\Support\RuntimeFactory;

describe('Runtime function values', function () {
    it('copies syntax positions and arguments while preserving computed color metadata', function () {
        $dynamicName = new StringNode('#{$name}');
        $syntax      = new FunctionNode('hsl', [new NumberNode(200), new NumberNode(50, '%'), new NumberNode(40, '%')], 3, true, 2, $dynamicName);
        $value       = new ColorFunctionValue($syntax, 'hwb', [210.0, 20.0, 40.0], 0.9999999, [0.2, 0.4, 0.6]);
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
            ->and($mapped->originChannels)->toBe([210.0, 20.0, 40.0])
            ->and($mapped->originAlpha)->toBe(0.9999999)
            ->and($mapped->arguments[0]->value)->toBe(201)
            ->and($value->arguments[0]->value)->toBe(200)
            ->and(AstValueClassifier::fromNode($mapped))->toBe(SassValueType::Color)
            ->and(AstValueComparator::equals($value, $copy))->toBeTrue()
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($value)))->toBe('hsl(200, 50%, 40%)');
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
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toBe('custom(2)');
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
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($result)))->toBe('unknown(2)');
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

    it('executes the original locked body with raw named arguments from the call scope', function () {
        $scope      = new Scope();
        $definition = new CallableDefinition([new ArgumentNode('amount')], [new ReturnNode(new VariableReferenceNode('amount'))], $scope, 3);
        $reference  = new FunctionReference('saved', 'detached', $scope, $definition);

        $scope->setFunction('saved', new CallableDefinition([], [new ReturnNode(new NumberNode(99))], $scope, 8));

        $env = new Environment();
        $env->getCurrentScope()->setVariable('input', new NumberNode(7));

        $argument   = new NamedArgumentNode('amount', new VariableReferenceNode('input'));
        $invocation = new FunctionInvocation($reference, [$argument], 14);

        expect(fn() => (new ValueFactory())->fromAst($invocation))->toThrow(LogicException::class);

        $value = RuntimeFactory::createRuntime()->evaluation()->evaluateValue($invocation, $env);

        expect($value)->toBeInstanceOf(NumberNode::class)
            ->and($value->value)->toBe(7)
            ->and($invocation->arguments)->toBe([$argument])
            ->and($invocation->reference->lockedDefinition)->toBe($definition)
            ->and($invocation->line)->toBe(14)
            ->and((new ValueSerializer())->serialize((new ValueFactory())->fromAst($value)))->toBe('7');
    });

    it('evaluates a default expression against the live definition closure after its caller exits', function () {
        $scope = new Scope();
        $scope->setVariable('default', new NumberNode(2));

        $definition = new CallableDefinition(
            [new ArgumentNode('amount', new VariableReferenceNode('default'))],
            [new ReturnNode(new VariableReferenceNode('amount'))],
            $scope,
            3,
        );

        $invocation = new FunctionInvocation(
            new FunctionReference('saved', lockedDefinition: $definition),
            [],
        );

        $scope->setVariable('default', new NumberNode(6));

        unset($scope, $definition);

        $result = RuntimeFactory::createRuntime()->evaluation()->evaluateValue(
            $invocation,
            new Environment(),
        );

        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(6);
    });
});
