<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\ModuleVariableAssigner;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;

describe('ModuleVariableAssigner', function () {
    beforeEach(function () {
        $this->registry = new FunctionRegistry();

        $this->evaluation = new class implements AstValueEvaluatorInterface {
            public array $calls = [];

            public function evaluate(AstNode $node, Environment $env): SassValue
            {
                $this->calls[] = [$node, $env];

                return new SassNumber(7, 'px');
            }
        };

        $this->assigner    = new ModuleVariableAssigner($this->registry, $this->evaluation);
        $this->env         = new Environment();
        $this->moduleScope = new Scope();

        $this->env->getCurrentScope()->addModule('theme', $this->moduleScope);
    });

    it(
        'evaluates the value in the caller environment and assigns it to the module',
        function () {
            $this->moduleScope->setVariableLocal('gap', new SassNumber(0));

            $node = new ModuleVarDeclarationNode(
                'theme',
                'gap',
                new StringNode('expression'),
            );

            $this->assigner->assign($node, $this->env);

            $value = $this->moduleScope->findVariableEntry('gap')?->value;

            expect($value)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $value */
            expect($value->value)->toBe(7)
                ->and($value->unit)->toBe('px')
                ->and($this->evaluation->calls)->toBe([[$node->value, $this->env]])
                ->and($this->env->getCurrentScope()->hasVariable('gap'))->toBeFalse();
        },
    );

    it('rejects unknown modules before evaluating the expression', function () {
        expect(fn() => $this->assigner->assign(
            new ModuleVarDeclarationNode(
                'missing',
                'gap',
                new StringNode('expression'),
            ),
            $this->env,
        ))->toThrow(ModuleResolutionException::class, "Module 'missing' not found.");

        expect($this->evaluation->calls)->toBe([]);
    });

    it('rejects private variables before evaluating the expression', function () {
        expect(fn() => $this->assigner->assign(
            new ModuleVarDeclarationNode(
                'theme',
                '-secret',
                new StringNode('expression'),
            ),
            $this->env,
        ))->toThrow(UndefinedSymbolException::class);

        expect($this->evaluation->calls)->toBe([]);
    });

    it(
        'rejects absent or imported-only variables before evaluating the expression',
        function (bool $imported) {
            if ($imported) {
                $this->moduleScope->setVariableLocal('hidden', new SassNumber(3));
                $this->moduleScope->markImportedMember('hidden', ModuleMemberKind::Variable);
            }

            expect(fn() => $this->assigner->assign(
                new ModuleVarDeclarationNode(
                    'theme',
                    'hidden',
                    new StringNode('expression'),
                ),
                $this->env,
            ))->toThrow(
                UndefinedSymbolException::class,
                "Undefined variable \$hidden in module 'theme'.",
            );

            expect($this->evaluation->calls)->toBe([]);
        },
    )->with([false, true]);

    it(
        'uses current builtin aliases and rejects writes before evaluating the expression',
        function () {
            $this->registry->registerUse('sass:math', 'numbers');

            expect(fn() => $this->assigner->assign(
                new ModuleVarDeclarationNode(
                    'numbers',
                    'pi',
                    new StringNode('expression'),
                ),
                $this->env,
            ))->toThrow(CannotModifyBuiltInVariableException::class);

            expect($this->evaluation->calls)->toBe([]);
        },
    );

    it(
        'preserves builtin origin through forwards and only skips a supplied default',
        function (bool $default) {
            $origin = new Scope();
            $value = new SassNumber(3);
            $origin->setVariableLocal('pi', $value);
            $origin->markAsBuiltinModuleScope();
            $this->moduleScope->trackForwardedVariable(
                'x-pi',
                $origin,
                'pi',
            );
            $node = new ModuleVarDeclarationNode(
                'theme',
                'x-pi',
                new StringNode('expression'),
                $default,
            );

            if ($default) {
                $this->assigner->assign($node, $this->env);
            } else {
                expect(fn() => $this->assigner->assign($node, $this->env))
                    ->toThrow(CannotModifyBuiltInVariableException::class);
            }

            expect($this->evaluation->calls)->toBe($default ? [] : [[$node->value, $this->env]])
                ->and($origin->findVariableEntry('pi')?->value)->toBe($value);
        },
    )->with([false, true]);

    it(
        'rejects initialization of a null builtin binding after evaluating the default',
        function () {
            $origin = new Scope();
            $value = SassNull::instance();
            $origin->setVariableLocal('pi', $value);
            $origin->markAsBuiltinModuleScope();
            $this->moduleScope->trackForwardedVariable(
                'x-pi',
                $origin,
                'pi',
            );
            $node = new ModuleVarDeclarationNode(
                'theme',
                'x-pi',
                new StringNode('expression'),
                true,
            );

            expect(fn() => $this->assigner->assign($node, $this->env))
                ->toThrow(CannotModifyBuiltInVariableException::class);
            expect($this->evaluation->calls)->toBe([[$node->value, $this->env]])
                ->and($origin->findVariableEntry('pi')?->value)->toBe($value);
        },
    );

    it('preserves an existing value when assigning a default', function () {
        $original = new SassNumber(3, 'px');

        $this->moduleScope->setVariableLocal('gap', $original);

        $this->assigner->assign(
            new ModuleVarDeclarationNode(
                'theme',
                'gap',
                new StringNode('expression'),
                true,
            ),
            $this->env,
        );

        expect($this->moduleScope->findVariableEntry('gap')?->value)->toBe($original);
    });

    it('keeps reassignment of imported variables local to the importing module', function () {
        $origin   = new Scope();
        $original = new SassNumber(3, 'px');

        $origin->setVariableLocal('gap', $original);

        $this->moduleScope->setVariableLocal('gap', $original);

        $this->moduleScope->trackImportedVariable(
            'gap',
            $origin,
            'gap',
        );

        $this->assigner->assign(
            new ModuleVarDeclarationNode(
                'theme',
                'gap',
                new StringNode('expression'),
            ),
            $this->env,
        );

        expect($this->moduleScope->findVariableEntry('gap')?->value)->toBeInstanceOf(
            SassNumber::class,
        )
            ->and($this->moduleScope->findVariableEntry('gap')?->value)->not->toBe($original)
            ->and($origin->findVariableEntry('gap')?->value)->toBe($original);
    });

    it('updates the defining binding through renamed forwarded exports', function () {
        $middle = new Scope();
        $origin = new Scope();
        $origin->setVariableLocal('size', new SassNumber(3));

        $this->moduleScope->trackForwardedVariable(
            'gap',
            $middle,
            'spacing',
        );

        $middle->trackForwardedVariable(
            'spacing',
            $origin,
            'size',
        );

        $this->assigner->assign(
            new ModuleVarDeclarationNode(
                'theme',
                'gap',
                new StringNode('expression'),
            ),
            $this->env,
        );

        expect($origin->findVariableEntry('size')?->value)->toBeInstanceOf(SassNumber::class)
            ->and($middle->findModuleVariableEntry('spacing')?->value)->toBe(
                $origin->findVariableEntry('size')?->value,
            )
            ->and($this->moduleScope->hasVariable('gap'))->toBeFalse()
            ->and($this->evaluation->calls)->toHaveCount(1);
    });
});
