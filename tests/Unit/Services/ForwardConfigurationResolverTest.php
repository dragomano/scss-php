<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\ForwardConfigurationResolver;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Forward configuration', function () {
    beforeEach(function () {
        $this->evaluation    = mock(AstValueEvaluatorInterface::class);
        $this->configuration = new ForwardConfigurationResolver($this->evaluation);
        $this->env           = new Environment();
    });

    it('keeps builtin configuration explicit without inheriting caller variables', function () {
        $expression = new NumberNode(2);
        $value = new SassNumber(2);
        $this->env->getCurrentScope()->setIncomingConfiguration(['pi' => new SassNumber(3)]);
        $this->env->enterScope();
        $node = new ForwardNode('sass:math', configuration: ['pi' => ['value' => $expression, 'default' => false]]);
        $this->evaluation->shouldReceive('evaluate')->once()->with($expression, $this->env)->andReturn($value);

        expect($this->configuration->resolve(new ForwardNode('sass:math'), $this->env))->toBe([])
            ->and($this->configuration->resolve($node, $this->env))->toBe(['pi' => $value]);
    });

    it('returns an empty configuration without evaluating values', function () {
        $this->evaluation->shouldNotReceive('evaluate');

        expect($this->configuration->resolve(new ForwardNode('theme'), $this->env))->toBe([]);
    });

    it('evaluates explicit entries once in declaration order using the caller environment', function () {
        $left       = new StringNode('left expression');
        $right      = new StringNode('right expression');
        $leftValue  = new SassNumber(4, 'px');
        $rightValue = new SassNumber(8, 'px');

        $this->env->getCurrentScope()->setVariableLocal('left', new SassString('existing'));

        $calls = [];

        $this->evaluation->shouldReceive('evaluate')->twice()->andReturnUsing(
            function (AstNode $node, Environment $env) use ($left, $right, $leftValue, $rightValue, &$calls): SassValue {
                expect($env)->toBe($this->env);
                $calls[] = $node;

                return $node === $left ? $leftValue : $rightValue;
            },
        );

        $node = new ForwardNode('theme', configuration: [
            'left'  => ['value' => $left, 'default' => false],
            'right' => ['value' => $right, 'default' => false],
        ]);

        expect($this->configuration->resolve($node, $this->env))->toBe(['left' => $leftValue, 'right' => $rightValue])
            ->and($calls)->toBe([$left, $right])
            ->and($node->configuration['left']['value'])->toBe($left)
            ->and($this->env->getCurrentScope()->findVariableEntry('left')?->value)->toEqual(new SassString('existing'));
    });

    it('reuses non-null variables for default entries before configured values', function (SassValue $value) {
        $this->env->getCurrentScope()->setVariableLocal('size', $value);
        $this->env->getCurrentScope()->setConfiguredVariables(['size' => new SassNumber(10)]);
        $this->evaluation->shouldNotReceive('evaluate');

        $node = new ForwardNode('theme', configuration: ['size' => ['value' => new StringNode('fallback'), 'default' => true]]);

        expect($this->configuration->resolve($node, $this->env))->toBe(['size' => $value]);
    })->with([
        'false'        => [fn() => SassBoolean::fromBool(false)],
        'zero'         => [fn() => new SassNumber(0)],
        'empty string' => [fn() => new SassString('')],
    ]);

    it('reads normalized configured values from a parent when the variable is absent', function () {
        $value = new SassNumber(3, 'px');

        $this->env->getCurrentScope()->setConfiguredVariables(['line-height' => $value]);
        $this->env->enterScope();
        $this->evaluation->shouldNotReceive('evaluate');

        $node = new ForwardNode('theme', configuration: ['line_height' => ['value' => new StringNode('fallback'), 'default' => true]]);

        expect($this->configuration->resolve($node, $this->env))->toBe(['line_height' => $value]);
    });

    it('evaluates defaults when values are missing or Sass null', function (string $source) {
        $scope = $this->env->getCurrentScope();

        if ($source === 'variable') {
            $scope->setVariableLocal('size', SassNull::instance());
            $scope->setConfiguredVariables(['size' => new SassNumber(10)]);
        } elseif ($source === 'configured') {
            $scope->setConfiguredVariables(['size' => SassNull::instance()]);
        } elseif ($source === 'masked configuration') {
            $scope->setConfiguredVariables(['size' => new SassNumber(10)]);
            $this->env->enterScope();
            $this->env->getCurrentScope()->setConfiguredVariables(['size' => SassNull::instance()]);
        }

        $expression = new StringNode('fallback');
        $value      = new SassNumber(4);

        $this->evaluation->shouldReceive('evaluate')->once()->with($expression, $this->env)->andReturn($value);

        $node = new ForwardNode('theme', configuration: ['size' => ['value' => $expression, 'default' => true]]);

        expect($this->configuration->resolve($node, $this->env))->toBe(['size' => $value]);
    })->with(['missing', 'variable', 'configured', 'masked configuration']);

    it('uses the nearest non-empty incoming configuration and retains unmatched keys', function () {
        $outer     = new SassString('outer');
        $incoming  = new SassString('incoming');
        $plain     = new SassString('plain');
        $emptyName = new SassString('empty name');
        $expression = new StringNode('explicit');
        $explicit  = new SassString('explicit');

        $scope = $this->env->getCurrentScope();
        $scope->setIncomingConfiguration(['theme-outer' => $outer]);

        $this->env->enterScope();

        $nearest = $this->env->getCurrentScope();
        $nearest->setIncomingConfiguration(['theme-size' => $incoming, 'other' => $plain, 'theme-' => $emptyName]);

        $this->env->enterScope();
        $this->evaluation->shouldReceive('evaluate')->once()->with($expression, $this->env)->andReturn($explicit);

        $node = new ForwardNode('theme', 'theme-', configuration: ['size' => ['value' => $expression, 'default' => false]]);

        expect($this->configuration->resolve($node, $this->env))->toBe(['size' => $explicit, 'other' => $plain, '' => $emptyName])
            ->and($nearest->getIncomingConfiguration())->toBe(['theme-size' => $incoming, 'other' => $plain, 'theme-' => $emptyName]);
    });

    it('passes through incoming keys when the prefix is absent', function (?string $prefix) {
        $values = ['size' => new SassNumber(2), 'tone' => SassNull::instance()];

        $this->env->getCurrentScope()->setIncomingConfiguration($values);
        $this->evaluation->shouldNotReceive('evaluate');

        expect($this->configuration->resolve(new ForwardNode('theme', $prefix), $this->env))->toBe($values);
    })->with([null, '']);

    it('keeps an explicitly computed Sass null ahead of incoming configuration', function () {
        $expression = new StringNode('null expression');
        $value      = SassNull::instance();

        $this->env->getCurrentScope()->setIncomingConfiguration(['tone' => new SassString('incoming')]);
        $this->evaluation->shouldReceive('evaluate')->once()->with($expression, $this->env)->andReturn($value);

        $node = new ForwardNode('theme', configuration: ['tone' => ['value' => $expression, 'default' => false]]);

        expect($this->configuration->resolve($node, $this->env))->toBe(['tone' => $value]);
    });

    it('reads changed incoming configurations on successive calls', function () {
        $outer  = $this->env->getCurrentScope();
        $first  = new SassNumber(1);
        $second = new SassNumber(2);

        $outer->setIncomingConfiguration(['size' => $first]);

        $this->env->enterScope();

        $inner = $this->env->getCurrentScope();
        $node  = new ForwardNode('theme');

        $this->evaluation->shouldNotReceive('evaluate');

        expect($this->configuration->resolve($node, $this->env))->toBe(['size' => $first]);
        $inner->setIncomingConfiguration(['size' => $second]);
        expect($this->configuration->resolve($node, $this->env))->toBe(['size' => $second]);
        $inner->setIncomingConfiguration([]);
        $outer->setIncomingConfiguration(['size' => $second]);
        expect($this->configuration->resolve($node, $this->env))->toBe(['size' => $second]);
    });

    it('does not suppress evaluation errors or change the caller scope', function () {
        $expression = new StringNode('failing expression');
        $error      = new LogicException('Cannot evaluate configuration.');
        $scope      = $this->env->getCurrentScope();

        $this->evaluation->shouldReceive('evaluate')->once()->with($expression, $this->env)->andThrow($error);

        $node = new ForwardNode('theme', configuration: ['size' => ['value' => $expression, 'default' => false]]);

        expect(fn() => $this->configuration->resolve($node, $this->env))->toThrow($error)
            ->and($this->env->getCurrentScope())->toBe($scope);
    });

    it('returns import configuration unchanged when the prefix is absent', function (?string $prefix) {
        $values = ['color' => new SassString('red')];

        $this->env->getCurrentScope()->setVariableLocal('color', new SassString('ignored'));
        $this->evaluation->shouldNotReceive('evaluate');

        expect($this->configuration->applyImportVariables(new ForwardNode('theme', $prefix), $this->env, $values))->toBe($values);
    })->with([null, '']);

    it('pulls matching import variables without overwriting configuration or copying parent-only variables', function () {
        $parent = $this->env->getCurrentScope();
        $parent->setVariableLocal('theme-parent', new SassString('parent'));

        $this->env->enterScope();

        $scope  = $this->env->getCurrentScope();
        $color  = new SassString('red');
        $preset = SassNull::instance();

        $scope->setVariableLocal('theme-color', $color);
        $scope->setVariableLocal('theme-gap', new SassString('1rem'));
        $scope->setVariableLocal('theme-', new SassString('no name'));
        $scope->setVariableLocal('other-value', new SassString('ignored'));

        $original  = ['gap' => $preset];
        $variables = $scope->getVariables();

        $this->evaluation->shouldNotReceive('evaluate');

        expect($this->configuration->applyImportVariables(new ForwardNode('theme', 'theme-'), $this->env, $original))
            ->toBe(['gap' => $preset, 'color' => $color])
            ->and($original)->toBe(['gap' => $preset])
            ->and($scope->getVariables())->toBe($variables);
    });
});
