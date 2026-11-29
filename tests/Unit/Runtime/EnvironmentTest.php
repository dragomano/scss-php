<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;

describe('Environment', function () {
    beforeEach(function () {
        $this->env = new Environment();
    });

    it('starts with a root scope', function () {
        expect($this->env->getCurrentScope())->toBeInstanceOf(Scope::class)
            ->and($this->env->getGlobalScope())->toBe($this->env->getCurrentScope());
    });

    it('enterScope() pushes a new child scope', function () {
        $root = $this->env->getCurrentScope();

        $this->env->enterScope();

        $current = $this->env->getCurrentScope();
        expect($current)->not->toBe($root)
            ->and($current->getParent())->toBe($root);
    });

    it('exitScope() restores the previous scope', function () {
        $root = $this->env->getCurrentScope();

        $this->env->enterScope();
        $this->env->exitScope();

        expect($this->env->getCurrentScope())->toBe($root);
    });

    it('nested scopes are isolated', function () {
        $this->env->enterScope();
        $this->env->getCurrentScope()->setVariable('inner', new SassString('only-inner'));
        $this->env->exitScope();

        expect($this->env->getCurrentScope()->hasVariable('inner'))->toBeFalse();
    });

    it('getGlobalScope() always returns root scope', function () {
        $root = $this->env->getGlobalScope();

        $this->env->enterScope();
        $this->env->enterScope();

        expect($this->env->getGlobalScope())->toBe($root);
    });

    it('enterScope() with explicit parent uses provided parent', function () {
        $separate = new Scope();
        $separate->setVariable('x', new SassString('from-separate'));

        $this->env->enterScope($separate);

        expect($this->env->getCurrentScope()->getVariable('x'))->toBeInstanceOf(
            SassString::class,
        );

        $this->env->exitScope();
    });

    it('multiple enter/exit pairs balance correctly', function () {
        $root = $this->env->getCurrentScope();

        $this->env->enterScope();
        $this->env->enterScope();
        $this->env->exitScope();
        $this->env->exitScope();

        expect($this->env->getCurrentScope())->toBe($root);
    });

    it('exitScope() falls back to current scope parent when stack is empty', function () {
        $root = new Scope();
        $env  = new Environment(new Scope($root));

        $env->exitScope();

        expect($env->getCurrentScope())->toBe($root);
    });

    it('findVariableBinding() falls back to the global scope of stacked scopes', function () {
        $root = $this->env->getCurrentScope();
        $root->setVariable(
            'x',
            new SassString('global-value'),
            line: 6,
        );

        $this->env->enterScope();
        $this->env->enterScope(new Scope());

        expect($this->env->findVariableBinding('x'))->toBe($root->findVariableEntry('x'))
            ->and($this->env->findVariableBinding('x')?->line)->toBe(6)
            ->and($this->env->findVariableBinding('missing'))->toBeNull();
    });

    it(
        'returns the nearest stacked global entry even when its value is Sass null',
        function () {
            $root = $this->env->getCurrentScope();
            $root->setVariableLocal(
                'some_value',
                new SassString('outer'),
                line: 2,
            );

            $nearer = new Scope();
            $null   = SassNull::instance();

            $nearer->setVariableLocal(
                'some-value',
                $null,
                line: 9,
            );

            $this->env->enterScope($nearer);
            $this->env->enterScope(new Scope());

            expect($this->env->findVariableBinding('some_value'))->toBe(
                $nearer->findVariableEntry('some-value'),
            )
                ->and($this->env->findVariableBinding('some_value')?->value)->toBe($null)
                ->and($this->env->findVariableBinding('some_value')?->line)->toBe(9);

            $this->env->exitScope();
            $this->env->exitScope();
            $this->env->enterScope(new Scope());

            expect($this->env->findVariableBinding('some-value'))->toBe(
                $root->findVariableEntry('some_value'),
            );
        },
    );
});
