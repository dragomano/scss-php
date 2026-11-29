<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\ModuleExportMerger;

describe('Forwarded builtin exports', function () {
    it('normalizes names with and without forward rules', function () {
        $plain    = new ForwardedBuiltinModule('math');
        $filtered = $plain->forward(new ModuleForwardRule('my_', 'show', ['my-is-unitless']));

        expect($plain->resolveCallableName('is_unitless'))->toBe('is-unitless')
            ->and($plain->resolveCallableName('é_value'))->toBe('é-value')
            ->and($plain->resolveCallableName('_é'))->toBeNull()
            ->and($filtered->resolveCallableName('my_is_unitless'))->toBe('is-unitless')
            ->and($filtered->resolveCallableName('my_is_finite'))->toBeNull()
            ->and($filtered->exportCallableName('is_unitless'))->toBe('my-is-unitless');
    });

    it(
        'applies visibility to the prefixed name in separate variable and callable namespaces',
        function () {
            $rule = new ModuleForwardRule(
                'brand_',
                'show',
                [
                    '',
                    '$brand-value',
                    'brand-function',
                    'brand_function',
                ],
            );

            expect($rule->exportName('value'))->toBe('brand_value')
                ->and($rule->allows('value', true))->toBeTrue()
                ->and($rule->allows('value', false))->toBeFalse()
                ->and($rule->allows('function', false))->toBeTrue()
                ->and($rule->allows('function', true))->toBeFalse()
                ->and($rule->importCallableName('brand_function'))->toBe('function')
                ->and($rule->importCallableName('brand_value'))->toBeNull()
                ->and($rule->importCallableName('other-function'))->toBeNull()
                ->and($rule->importCallableName('brand_'))->toBeNull();
        },
    );

    it('preserves unrestricted and hidden member policies', function () {
        $all    = new ModuleForwardRule();
        $hidden = new ModuleForwardRule(
            '',
            'hide',
            ['$value', 'function'],
        );

        expect($all->allows('value', true))->toBeTrue()
            ->and($all->importCallableName('some_value'))->toBe('some-value')
            ->and($hidden->allows('value', true))->toBeFalse()
            ->and($hidden->allows('value', false))->toBeTrue()
            ->and($hidden->allows('function', false))->toBeFalse()
            ->and($hidden->allows('function', true))->toBeTrue();
    });

    it('composes forward rules without changing the upstream exports', function () {
        $base  = new ForwardedBuiltinModule('math', [
            new ModuleForwardRule(
                'm-',
                'show',
                ['m-abs', 'm-round'],
            ),
        ]);
        $outer = $base->forward(new ModuleForwardRule('t-', 'hide', ['t-m-round']));

        expect($base->resolveCallableName('m-round'))->toBe('round')
            ->and($outer->module)->toBe('math')
            ->and($outer->resolveCallableName('t-m-abs'))->toBe('abs')
            ->and($outer->resolveCallableName('t-m-round'))->toBeNull()
            ->and($outer->resolveCallableName('t-m-ceil'))->toBeNull()
            ->and($outer->exportCallableName('abs'))->toBe('t-m-abs')
            ->and($outer->exportCallableName('round'))->toBeNull()
            ->and($outer->exportCallableName('ceil'))->toBeNull();
    });

    it('excludes private names at every forward boundary', function () {
        $plain   = new ForwardedBuiltinModule('math');
        $private = $plain->forward(new ModuleForwardRule('_m-'));
        $outer   = $private->forward(new ModuleForwardRule('public-'));

        expect($plain->resolveCallableName('abs'))->toBe('abs')
            ->and($plain->resolveCallableName('_secret'))->toBeNull()
            ->and($plain->exportCallableName('_secret'))->toBeNull()
            ->and($private->exportCallableName('abs'))->toBeNull()
            ->and($private->resolveCallableName('_m-abs'))->toBeNull()
            ->and($outer->exportCallableName('abs'))->toBeNull()
            ->and($outer->resolveCallableName('public-_m-abs'))->toBeNull();
    });

    it(
        'uses the same canonical binding for calls and listings without executing it',
        function () {
            $scope = new Scope();
            $scope->addForwardedBuiltin(new ForwardedBuiltinModule('absent'));
            $scope->addForwardedBuiltin(new ForwardedBuiltinModule('math', [
                new ModuleForwardRule(
                    'm-',
                    'show',
                    ['m-abs', 'm-round'],
                ),
            ]), );
            $scope->addForwardedBuiltin(new ForwardedBuiltinModule('math', [
                new ModuleForwardRule(
                    'm-',
                    'show',
                    ['m-abs'],
                ),
            ]), );
            $scope->defineFunction(
                'm-round',
                [],
                [],
            );

            $registry = new FunctionRegistry();
            $registry->registerUse('sass:string', 'math');

            $binding = $registry->resolveForwardedFunctionBinding($scope, 'm_abs');

            expect($binding)->not->toBeNull()
                ->and($binding)->toBe(
                    $registry->resolveForwardedBuiltinFunctionBinding('math', 'abs'),
                )
                ->and($registry->forwardedFunctionBindings($scope))->toBe(['m-abs' => $binding])
                ->and($registry->resolveForwardedFunctionBinding($scope, 'other'))->toBeNull()
                ->and($registry->forwardedFunctionBindings(new Scope()))->toBe([]);
        },
    );

    it('forwards builtin metadata through the same merger as user exports', function () {
        $source = new Scope();
        $source->addForwardedBuiltin(
            new ForwardedBuiltinModule('math', [new ModuleForwardRule('m-')]),
        );

        $target = new Scope();
        (new ModuleExportMerger())->merge(
            $source,
            $target,
            't-',
            'show',
            ['t-m-abs'],
        );

        $registry = new FunctionRegistry();

        expect($source->getForwardedBuiltins())->toHaveCount(1)
            ->and($target->getForwardedBuiltins())->toHaveCount(1)
            ->and($registry->forwardedFunctionBindings($target))->toBe([
                't-m-abs' => $registry->resolveForwardedBuiltinFunctionBinding('math', 'abs'),
            ])
            ->and($registry->resolveForwardedFunctionBinding($target, 't-m-round'))->toBeNull()
            ->and(
                $registry->resolveForwardedFunctionBinding($source, 'm-round'),
            )->not->toBeNull();
    });
});
