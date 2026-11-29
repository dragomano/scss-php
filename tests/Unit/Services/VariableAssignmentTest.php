<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\VariableAssignment;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('VariableAssignment', function () {
    beforeEach(function () {
        $this->evaluation = new class implements AstValueEvaluatorInterface {
            public array $calls = [];

            public function evaluate(AstNode $node, Environment $env): SassValue
            {
                $this->calls[] = [$node, $env];

                if ($node instanceof StringNode && $node->value === 'fail') {
                    throw new LogicException('Default evaluation failed.');
                }

                return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
            }
        };
        $this->assignment = new VariableAssignment($this->evaluation, new VariableResolver(mock(
            ValueEvaluatorInterface::class,
        )));
        $this->env = new Environment();
    });

    it(
        'preserves a defined non-null entry without evaluating the default',
        function (SassValue $value) {
            $scope = $this->env->getCurrentScope();
            $scope->setVariableLocal(
                'some_value',
                $value,
                line: 3,
            );
            $entry = $scope->findVariableEntry('some-value');

            expect($this->assignment->assign(
                'some-value',
                new StringNode('fail'),
                $scope,
                $this->env,
                true,
                9,
            ), )
                ->toBeFalse()
                ->and($scope->findVariableEntry('some_value'))->toBe($entry)
                ->and($entry?->value)->toBe($value)
                ->and($entry?->line)->toBe(3)
                ->and($this->evaluation->calls)->toBe([]);
        },
    )->with([
        'number' => [fn() => new SassNumber(7)],
        'false' => [fn() => SassBoolean::fromBool(false)],
        'zero' => [fn() => new SassNumber(0)],
        'empty string' => [fn() => new SassString('')],
        'empty list' => [fn() => new SassList([])],
    ]);

    it(
        'uses inherited configuration without evaluating the default',
        function (SassValue $value) {
            $root = $this->env->getCurrentScope();
            $root->setConfiguredVariables(['some_value' => new VariableEntry($value)]);
            $this->env->enterScope();
            $scope = $this->env->getCurrentScope();
            $scope->setVariableLocal('some-value', SassNull::instance());

            expect($this->assignment->assign(
                'some_value',
                new StringNode('fail'),
                $scope,
                $this->env,
                true,
                9,
            ), )
                ->toBeTrue()
                ->and($scope->getVariable('some-value'))->toBe($value)
                ->and($scope->findVariableEntry('some-value')?->line)->toBe(9)
                ->and($root->hasVariable('some-value'))->toBeFalse()
                ->and($this->evaluation->calls)->toBe([]);
        },
    )->with([
        'number' => [fn() => new SassNumber(7)],
        'false' => [fn() => SassBoolean::fromBool(false)],
        'zero' => [fn() => new SassNumber(0)],
        'empty string' => [fn() => new SassString('')],
        'empty list' => [fn() => new SassList([])],
    ]);

    it(
        'preserves a visible prescan expression without evaluating either expression',
        function () {
            $root = $this->env->getCurrentScope();
            $root->setVariableExpression(
                'some_value',
                new FunctionNode('pending'),
                line: 4,
            );
            $binding = $root->findVariableBinding('some-value');

            $this->env->enterScope();
            $scope = $this->env->getCurrentScope();

            expect($this->assignment->assign(
                'some-value',
                new StringNode('fail'),
                $scope,
                $this->env,
                true,
            ), )
                ->toBeFalse()
                ->and($scope->findVariableBinding('some_value'))->toBe($binding)
                ->and($scope->getVariables())->toBe([])
                ->and($this->evaluation->calls)->toBe([]);
        },
    );

    it(
        'evaluates a default for a raw null when a local null masks inherited configuration',
        function () {
            $root = $this->env->getCurrentScope();
            $parentValue = new SassNumber(7);
            $root->setVariableLocal('value', $parentValue);
            $root->setConfiguredVariables(['value' => new VariableEntry($parentValue)]);

            $this->env->enterScope();
            $scope = $this->env->getCurrentScope();
            $scope->setVariableExpression('value', new NullNode());
            $scope->setConfiguredVariables(
                ['value' => new VariableEntry(SassNull::instance())],
            );
            $value = new NumberNode(8);

            expect($this->assignment->assign(
                'value',
                $value,
                $scope,
                $this->env,
                true,
                9,
            ), )->toBeTrue()
                ->and($scope->getVariable('value'))->toEqual(new SassNumber(8))
                ->and($scope->findVariableEntry('value')?->line)->toBe(9)
                ->and($root->getVariable('value'))->toBe($parentValue)
                ->and($this->evaluation->calls)->toBe([[$value, $this->env]]);
        },
    );

    it(
        'evaluates once for missing or null bindings and configuration',
        function (bool $hasNull) {
            $scope = $this->env->getCurrentScope();

            if ($hasNull) {
                $scope->setVariableLocal('value', SassNull::instance());
                $scope->setConfiguredVariables(
                    ['value' => new VariableEntry(SassNull::instance())],
                );
            }

            $value = new NumberNode(8);

            expect($this->assignment->assign(
                'value',
                $value,
                $scope,
                $this->env,
                true,
                9,
            ), )->toBeTrue()
                ->and($scope->getVariable('value'))->toEqual(new SassNumber(8))
                ->and($scope->findVariableEntry('value')?->line)->toBe(9)
                ->and($this->evaluation->calls)->toBe([[$value, $this->env]]);
        },
    )->with([false, true]);

    it('preserves a lexical binding while initializing an absent local variable', function () {
        $root = $this->env->getCurrentScope();
        $value = new SassNumber(7);
        $root->setVariableLocal('value', $value);
        $this->env->enterScope();
        $scope = $this->env->getCurrentScope();

        expect($this->assignment->assign(
            'value',
            new StringNode('fail'),
            $scope,
            $this->env,
            true,
        ), )->toBeFalse()
            ->and($scope->getVariables())->toBe([])
            ->and($scope->getVariable('value'))->toBe($value)
            ->and($this->evaluation->calls)->toBe([]);

        expect($this->assignment->assign(
            'fresh',
            new NumberNode(7),
            $scope,
            $this->env,
            true,
        ), )->toBeTrue()
            ->and($scope->getVariables())->toEqual(['fresh' => $value]);
    });

    it(
        'evaluates in the caller environment and writes to the explicit destination',
        function () {
            $destination = new Scope();
            $value = new NumberNode(8);
            $destination->setVariableLocal('value', new SassNumber(7));
            $destination->setConfiguredVariables(
                ['value' => new VariableEntry(new SassNumber(9))],
            );

            expect($this->assignment->assign(
                'value',
                $value,
                $destination,
                $this->env,
                line: 4,
            ), )->toBeTrue()
                ->and($destination->getVariable('value'))->toEqual(new SassNumber(8))
                ->and($destination->findVariableEntry('value')?->line)->toBe(4)
                ->and($this->env->getCurrentScope()->getVariables())->toBe([])
                ->and($this->evaluation->calls)->toBe([[$value, $this->env]]);
        },
    );

    it('preserves the previous entry and environment after an evaluation error', function () {
        $scope = $this->env->getCurrentScope();
        $scope->setVariableLocal(
            'value',
            SassNull::instance(),
            line: 2,
        );
        $entry = $scope->findVariableEntry('value');

        expect(fn() => $this->assignment->assign(
            'value',
            new StringNode('fail'),
            $scope,
            $this->env,
            true,
        ), )
            ->toThrow(LogicException::class, 'Default evaluation failed.');

        expect($scope->findVariableEntry('value'))->toBe($entry)
            ->and($this->env->getCurrentScope())->toBe($scope);

        $value = new NumberNode(8);

        expect($this->assignment->assign('value', $value, $scope, $this->env, true))->toBeTrue()
            ->and($scope->getVariable('value'))->toEqual(new SassNumber(8));
    });
});
