<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\ModuleVariableAssigner;

describe('ModuleVariableAssigner', function () {
    beforeEach(function () {
        $this->registry = new FunctionRegistry();

        $this->evaluation = new class implements AstValueEvaluatorInterface {
            public array $calls = [];

            public function evaluate(AstNode $node, Environment $env): AstNode
            {
                $this->calls[] = [$node, $env];

                return new NumberNode(7, 'px');
            }
        };

        $this->assigner    = new ModuleVariableAssigner($this->registry, $this->evaluation);
        $this->env         = new Environment();
        $this->moduleScope = new Scope();

        $this->env->getCurrentScope()->addModule('theme', $this->moduleScope);
    });

    it('evaluates the value in the caller environment and assigns it to the module', function () {
        $node = new ModuleVarDeclarationNode('theme', 'gap', new StringNode('expression'));

        $this->assigner->assign($node, $this->env);

        $value = $this->moduleScope->getAstVariable('gap');

        expect($value)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $value */
        expect($value->value)->toBe(7)
            ->and($value->unit)->toBe('px')
            ->and($this->evaluation->calls)->toBe([[$node->value, $this->env]])
            ->and($this->env->getCurrentScope()->hasVariable('gap'))->toBeFalse();
    });

    it('rejects unknown modules before evaluating the expression', function () {
        expect(fn() => $this->assigner->assign(
            new ModuleVarDeclarationNode('missing', 'gap', new StringNode('expression')),
            $this->env,
        ))->toThrow(ModuleResolutionException::class, "Module 'missing' not found.");

        expect($this->evaluation->calls)->toBe([]);
    });

    it('rejects private variables before evaluating the expression', function () {
        expect(fn() => $this->assigner->assign(
            new ModuleVarDeclarationNode('theme', '-secret', new StringNode('expression')),
            $this->env,
        ))->toThrow(UndefinedSymbolException::class);

        expect($this->evaluation->calls)->toBe([]);
    });

    it('uses current builtin aliases and rejects writes before evaluating the expression', function () {
        $this->registry->registerUse('sass:math', 'numbers');

        expect(fn() => $this->assigner->assign(
            new ModuleVarDeclarationNode('numbers', 'pi', new StringNode('expression')),
            $this->env,
        ))->toThrow(CannotModifyBuiltInVariableException::class);

        expect($this->evaluation->calls)->toBe([]);
    });

    it('preserves an existing value when assigning a default', function () {
        $original = new NumberNode(3, 'px');

        $this->moduleScope->setVariableLocal('gap', $original);

        $this->assigner->assign(
            new ModuleVarDeclarationNode('theme', 'gap', new StringNode('expression'), true),
            $this->env,
        );

        expect($this->moduleScope->getAstVariable('gap'))->toBe($original);
    });

    it('keeps reassignment of imported variables local to the importing module', function () {
        $origin   = new Scope();
        $original = new NumberNode(3, 'px');

        $origin->setVariableLocal('gap', $original);

        $this->moduleScope->trackImportedVariable('gap', $origin, 'gap');

        $this->assigner->assign(
            new ModuleVarDeclarationNode('theme', 'gap', new StringNode('expression')),
            $this->env,
        );

        expect($this->moduleScope->getAstVariable('gap'))->toBeInstanceOf(NumberNode::class)
            ->and($this->moduleScope->getAstVariable('gap'))->not->toBe($original)
            ->and($origin->getAstVariable('gap'))->toBe($original);
    });

    it('writes through every forwarded origin while preserving renamed variables', function () {
        $middle = new Scope();
        $origin = new Scope();

        $this->moduleScope->trackForwardedVariable('gap', $middle, 'spacing');

        $middle->trackForwardedVariable('spacing', $origin, 'size');

        $this->assigner->assign(
            new ModuleVarDeclarationNode('theme', 'gap', new StringNode('expression')),
            $this->env,
        );

        expect($origin->getAstVariable('size'))->toBeInstanceOf(NumberNode::class)
            ->and($middle->getAstVariable('spacing'))->toBe($origin->getAstVariable('size'))
            ->and($this->moduleScope->hasVariable('gap'))->toBeFalse()
            ->and($this->evaluation->calls)->toHaveCount(1);
    });
});
