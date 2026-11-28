<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;

describe('VariableResolver', function () {
    beforeEach(function () {
        $this->evaluation = mock(ValueEvaluatorInterface::class);
        $this->evaluation->shouldNotReceive('evaluate');
    });
    it(
        'resolves current scope values and globals from an enclosing execution environment',
        function () {
            $resolver = new VariableResolver($this->evaluation);
            $env      = new Environment();
            $global   = new SassNumber(1);
            $local    = new SassNumber(2);

            $env->getCurrentScope()->setVariableLocal('gap', $global);
            $env->enterScope(new Scope());

            expect($resolver->resolve('gap', $env))->toBe($global);

            $env->getCurrentScope()->setVariableLocal('gap', $local);

            expect($resolver->resolve('gap', $env))->toBe($local);
        },
    );

    it(
        'resolves public module variables while rejecting private or missing members',
        function () {
            $resolver = new VariableResolver($this->evaluation);
            $env      = new Environment();
            $module   = new Scope();
            $value    = new SassNumber(3);

            $module->setVariableLocal('gap', $value);
            $module->setVariableLocal('_secret', $value);
            $env->getCurrentScope()->addModule('theme', $module);

            expect($resolver->resolve('theme.gap', $env))->toBe($value)
                ->and(fn() => $resolver->resolve('theme._secret', $env))->toThrow(
                    UndefinedSymbolException::class,
                )
                ->and(fn() => $resolver->resolve('theme.missing', $env))->toThrow(
                    UndefinedSymbolException::class,
                )
                ->and(fn() => $resolver->resolve('unknown.gap', $env))->toThrow(
                    ModuleResolutionException::class,
                )
                ->and(fn() => $resolver->resolve('missing', $env))->toThrow(
                    UndefinedSymbolException::class,
                )
                ->and(fn() => $resolver->resolve('theme.', $env))->toThrow(
                    LogicException::class,
                );
        },
    );

    it(
        'preserves null shadowing and observes replacement of local and module entries',
        function () {
            $resolver = new VariableResolver($this->evaluation);
            $env = new Environment();
            $env->getCurrentScope()->setVariableLocal('some_value', new SassNumber(1));
            $env->enterScope(new Scope());
            $scope = $env->getCurrentScope();
            $null = SassNull::instance();
            $scope->setVariableLocal('some-value', $null);
            $scope->addModule('theme', $scope);

            expect($resolver->resolve('some_value', $env))->toBe($null)
                ->and($resolver->resolve('theme.some_value', $env))->toBe($null);

            $updated = new SassNumber(2);
            $scope->setVariableLocal('some_value', $updated);

            expect($resolver->resolve('some-value', $env))->toBe($updated)
                ->and($resolver->resolve('theme.some-value', $env))->toBe($updated);
        },
    );
});
