<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\RawVariableBinding;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Runtime\VariableRegistry;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Variable bindings', function () {
    it(
        'keeps raw expressions separate from computed entries and preserves old snapshots',
        function () {
            $registry = new VariableRegistry();
            $expression = new FunctionNode('next');
            $registry->setExpression(
                'value',
                $expression,
                7,
            );
            $raw = $registry->getBinding('value');

            expect($raw)->toBeInstanceOf(RawVariableBinding::class)
                ->and($registry->findBinding('value'))->toBe($raw)
                ->and($raw->expression)->toBe($expression)
                ->and($raw->line())->toBe(7)
                ->and($raw->isNull())->toBeFalse()
                ->and($registry->has('value'))->toBeTrue()
                ->and($registry->findBinding('missing'))->toBeNull();

            foreach (['find', 'get', 'all'] as $method) {
                expect(fn() => $registry->$method('value'))
                    ->toThrow(
                        LogicException::class,
                        'An unevaluated variable binding is not a computed value.',
                    );
            }

            $value = SassNull::instance();
            $registry->set(
                'value',
                $value,
                9,
            );
            $ready = $registry->getBinding('value');

            expect($ready)->toBeInstanceOf(VariableEntry::class)
                ->and($ready->isNull())->toBeTrue()
                ->and($ready->line())->toBe(9)
                ->and($registry->get('value')->value)->toBe($value)
                ->and($raw->expression)->toBe($expression);

            $registry->setExpression('value', new NullNode());

            expect($registry->getBinding('value')->isNull())->toBeTrue()
                ->and($registry->getBinding('value')->line())->toBe(1)
                ->and($ready->value)->toBe($value);
        },
    );

    it(
        'resolves raw expressions in the reading environment with the exact evaluation options',
        function () {
            $env = new Environment();
            $scope = $env->getCurrentScope();
            $expression = new FunctionNode('next');
            $scope->setVariableExpression(
                'some_value',
                $expression,
                line: 12,
            );
            $raw = $scope->findVariableBinding('some-value');
            $options = new EvaluationOptions(
                skipSlashArithmetic: true,
                skipConcatenation: true,
            );
            $first = new SassNumber(1);
            $second = new SassNumber(2);
            $evaluation = mock(ValueEvaluatorInterface::class);
            $evaluation->shouldReceive('evaluate')->once()->with(
                $expression,
                $env,
                $options,
            )->andReturn($first);
            $evaluation->shouldReceive('evaluate')->once()->with(
                $expression,
                $env,
                EvaluationOptions::default(),
            )->andReturn($second);
            $resolver = new VariableResolver($evaluation);

            $env->enterScope(new Scope());

            expect($env->findVariableBinding('some-value'))->toBe($raw)
                ->and($resolver->resolve('some-value', $env, $options))->toBe($first)
                ->and($resolver->resolve('some_value', $env))->toBe($second)
                ->and($scope->findVariableBinding('some-value'))->toBe($raw)
                ->and($scope->findVariableDefinition('some_value')?->line())->toBe(12);
        },
    );

    it('returns a computed CSS call unchanged without evaluating it again', function () {
        $value = new SassCssFunction('custom', [new SassNumber(1)]);
        $env = new Environment();
        $env->getCurrentScope()->setVariableLocal('value', $value);
        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldNotReceive('evaluate');

        expect((new VariableResolver($evaluation))->resolve('value', $env))->toBe($value);
    });

    it(
        'resolves a lexical prescan binding before a computed value in the caller stack',
        function () {
            $env = new Environment();
            $caller = $env->getCurrentScope();
            $callerValue = new SassNumber(9);
            $caller->setVariableLocal('some-value', $callerValue);

            $closureScope = new Scope();
            $expression = new FunctionNode('pending');
            $closureScope->setVariableExpression(
                'some_value',
                $expression,
                line: 7,
            );
            $env->enterScope($closureScope);

            $evaluation = mock(ValueEvaluatorInterface::class);
            $result = SassNull::instance();
            $evaluation->shouldReceive('evaluate')->once()->with(
                $expression,
                $env,
                EvaluationOptions::default(),
            )->andReturn($result);
            $resolver = new VariableResolver($evaluation);

            expect($resolver->resolve('some-value', $env))->toBe($result)
                ->and($closureScope->findVariableBinding('some-value')?->line())->toBe(7)
                ->and($caller->getVariable('some-value'))->toBe($callerValue);
        },
    );

    it(
        'preserves raw declarations across lexical default checks until a real assignment replaces them',
        function () {
            $root = new Scope();
            $expression = new FunctionNode('next');
            $root->setVariableExpression(
                'some_value',
                $expression,
                line: 4,
            );
            $raw = $root->findVariableBinding('some-value');
            $child = new Scope($root);
            $child->setVariableExpression(
                'some-value',
                new StringNode('skipped'),
                default: true,
            );
            $child->setVariable(
                'some-value',
                new SassString('skipped'),
                default: true,
            );
            $child->setVariableLocal(
                'some-value',
                new SassString('skipped'),
                default: true,
            );
            $child->setVariable(
                'some-value',
                new SassString('skipped'),
                global: true,
                default: true,
            );

            expect($child->findVariableBinding('some_value'))->toBe($raw)
                ->and($child->getVariables())->toBe([]);

            $child->markAsFlowControlScope();
            $value = new SassString('computed');
            $child->setVariableLocal(
                'some_value',
                $value,
                line: 10,
            );

            expect($root->getVariable('some-value'))->toBe($value)
                ->and($root->findVariableBinding('some-value'))->toBeInstanceOf(
                    VariableEntry::class,
                )
                ->and($child->getVariables())->toBe([])
                ->and($raw->expression)->toBe($expression);
        },
    );

    it(
        'uses configured ready values for raw defaults and treats configured null as missing',
        function () {
            $root = new Scope();
            $configured = new SassNumber(0);
            $root->setConfiguredVariables(['some_value' => new VariableEntry($configured)]);
            $scope = new Scope($root);
            $scope->setVariableExpression('some-value', new NullNode());
            $scope->setVariableExpression(
                'some_value',
                new FunctionNode('unused'),
                default: true,
                line: 8,
            );

            expect($scope->getVariable('some-value'))->toBe($configured)
                ->and($scope->findVariableBinding('some_value')?->line())->toBe(8);

            $root->setConfiguredVariables(
                ['some_value' => new VariableEntry(SassNull::instance())],
            );
            $scope = new Scope($root);
            $expression = new FunctionNode('required');
            $scope->setVariableExpression(
                'some-value',
                $expression,
                default: true,
            );

            expect($scope->findVariableBinding('some_value'))->toBeInstanceOf(
                RawVariableBinding::class,
            )
                ->and($scope->findVariableBinding('some_value')?->expression)->toBe(
                    $expression,
                );
        },
    );

    it(
        'refuses to expose raw lexical bindings through computed value and module APIs',
        function () {
            $scope = new Scope();
            $scope->setVariableExpression('value', new NumberNode(1));

            foreach ([
                'getVariable',
                'findVariableEntry',
                'getVariables',
                'findModuleVariableEntry',
                'getModuleVariables',
            ] as $method) {
                expect(fn() => $scope->$method('value'))
                    ->toThrow(
                        LogicException::class,
                        'An unevaluated variable binding is not a computed value.',
                    );
            }
        },
    );
});
