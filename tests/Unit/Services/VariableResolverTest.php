<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\VariableResolver;

describe('VariableResolver', function () {
    it('resolves current scope values and globals from an enclosing execution environment', function () {
        $resolver = new VariableResolver();
        $env      = new Environment();
        $global   = new NumberNode(1);
        $local    = new NumberNode(2);

        $env->getCurrentScope()->setVariableLocal('gap', $global);
        $env->enterScope(new Scope());

        expect($resolver->resolve('gap', $env))->toBe($global);

        $env->getCurrentScope()->setVariableLocal('gap', $local);

        expect($resolver->resolve('gap', $env))->toBe($local);
    });

    it('resolves public module variables while rejecting private or missing members', function () {
        $resolver = new VariableResolver();
        $env      = new Environment();
        $module   = new Scope();
        $value    = new NumberNode(3);

        $module->setVariableLocal('gap', $value);
        $module->setVariableLocal('_secret', $value);
        $env->getCurrentScope()->addModule('theme', $module);

        expect($resolver->resolve('theme.gap', $env))->toBe($value)
            ->and(fn() => $resolver->resolve('theme._secret', $env))->toThrow(UndefinedSymbolException::class)
            ->and(fn() => $resolver->resolve('theme.missing', $env))->toThrow(UndefinedSymbolException::class)
            ->and(fn() => $resolver->resolve('unknown.gap', $env))->toThrow(ModuleResolutionException::class)
            ->and(fn() => $resolver->resolve('missing', $env))->toThrow(UndefinedSymbolException::class)
            ->and(fn() => $resolver->resolve('theme.', $env))->toThrow(LogicException::class);
    });
});
