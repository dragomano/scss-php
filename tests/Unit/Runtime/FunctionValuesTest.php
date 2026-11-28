<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Runtime function values', function () {
    it('preserves native color data stored in a variable', function () {
        $env = new Environment();
        $value = new SassColor(
            'hwb',
            [120.0, null, 40.0],
            null,
        );
        $env->getCurrentScope()->setVariableLocal('saved', $value);

        $resolved = RuntimeFactory::createRuntime()->evaluation()->evaluate(
            new VariableReferenceNode('saved'),
            $env,
        );

        expect($resolved)->toBe($value)
            ->and($env->getCurrentScope()->findVariableEntry('saved')?->value)->toBe($value)
            ->and($value->channels)->toBe([120.0, null, 40.0])
            ->and($value->alpha)->toBeNull();
    });

    it('preserves the identity of a stored CSS call after its name is redefined', function () {
        $env = new Environment();
        $scope = $env->getCurrentScope();
        $ready = new SassCssFunction(
            'custom',
            [new SassNumber(2)],
            parenthesized: 1,
        );
        $scope->setVariable('saved', $ready);
        $scope->setFunction(
            'custom',
            new CallableDefinition(
                [],
                [new ReturnNode(new NumberNode(99))],
                $scope,
                1,
            ),
        );

        $result = RuntimeFactory::createRuntime()->evaluation()->evaluate(
            new VariableReferenceNode('saved'),
            $env,
        );

        expect($result)->toBe($ready)
            ->and((new ValueSerializer())->serialize($result))->toBe('custom(2)');
    });

    it('executes a reference from its captured scope', function () {
        $scope = new Scope();
        $scope->setFunction(
            'saved',
            new CallableDefinition(
                [],
                [new ReturnNode(new NumberNode(7))],
                $scope,
                1,
            ),
        );

        $env = new Environment();
        $env->getCurrentScope()->setVariable(
            'callback',
            new SassFunctionRef('saved', capturedScope: $scope),
        );

        $invocation = new FunctionNode('call', [new VariableReferenceNode('callback')]);
        $result     = RuntimeFactory::createRuntime()->evaluation()->evaluate(
            $invocation,
            $env,
        );

        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(7);
    });

    it('formats a function reference through its display value', function () {
        $reference = new SassFunctionRef('index', 'string');

        expect((new ValueSerializer())->serialize($reference))->toBe('get-function("index")');
    });

    it('falls back to a qualified css call for a reference without a definition', function () {
        $env = new Environment();
        $env->getCurrentScope()->setVariable(
            'callback',
            new SassFunctionRef('unknown', 'tools'),
        );

        $invocation = new FunctionNode('call', [
            new VariableReferenceNode('callback'),
            new NumberNode(2),
        ]);
        $result     = RuntimeFactory::createRuntime()->evaluation()->evaluate(
            $invocation,
            $env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and((new ValueSerializer())->serialize($result))->toBe('unknown(2)');
    });

    it(
        'invokes a locked definition before looking up a builtin with the same name',
        function () {
            $env        = new Environment();
            $scope      = $env->getCurrentScope();
            $definition = new CallableDefinition(
                [],
                [
                    new ReturnNode(new NumberNode(101)),
                ],
                $scope,
                1,
            );
            $scope->setVariable(
                'callback',
                new SassFunctionRef('length', lockedDefinition: $definition),
            );

            $call       = new FunctionNode(
                'call',
                [new VariableReferenceNode('callback')],
                14,
            );
            $result     = RuntimeFactory::createRuntime()->evaluation()->evaluate($call, $env);

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(101);
        },
    );

    it(
        'executes the original locked body with raw named arguments from the call scope',
        function () {
            $scope      = new Scope();
            $definition = new CallableDefinition(
                [new ArgumentNode('amount')],
                [
                    new ReturnNode(new VariableReferenceNode('amount')),
                ],
                $scope,
                3,
            );
            $reference  = new SassFunctionRef(
                'saved',
                'detached',
                $scope,
                $definition,
            );

            $scope->setFunction(
                'saved',
                new CallableDefinition(
                    [],
                    [new ReturnNode(new NumberNode(99))],
                    $scope,
                    8,
                ),
            );

            $env = new Environment();
            $env->getCurrentScope()->setVariable('input', new SassNumber(7));
            $env->getCurrentScope()->setVariable('callback', $reference);

            $callback = new VariableReferenceNode('callback');
            $argument = new NamedArgumentNode('amount', new VariableReferenceNode('input'));
            $call     = new FunctionNode(
                'call',
                [$callback, $argument],
                14,
            );
            $value    = RuntimeFactory::createRuntime()->evaluation()->evaluate($call, $env);

            expect($value)->toBeInstanceOf(SassNumber::class)
                ->and($value->value)->toBe(7)
                ->and($call->arguments)->toBe([$callback, $argument])
                ->and($reference->lockedDefinition)->toBe($definition)
                ->and($call->line)->toBe(14)
                ->and((new ValueSerializer())->serialize($value))->toBe('7');
        },
    );

    it(
        'evaluates a default expression against the live definition closure after its caller exits',
        function () {
            $scope = new Scope();
            $scope->setVariable('default', new SassNumber(2));

            $definition = new CallableDefinition(
                [new ArgumentNode('amount', new VariableReferenceNode('default'))],
                [new ReturnNode(new VariableReferenceNode('amount'))],
                $scope,
                3,
            );

            $env = new Environment();
            $env->getCurrentScope()->setVariable(
                'callback',
                new SassFunctionRef('saved', lockedDefinition: $definition),
            );
            $invocation = new FunctionNode('call', [new VariableReferenceNode('callback')]);

            $scope->setVariable('default', new SassNumber(6));

            unset($scope, $definition);

            $result = RuntimeFactory::createRuntime()->evaluation()->evaluate(
                $invocation,
                $env,
            );

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(6);
        },
    );
});
