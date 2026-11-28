<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ImportedCallable;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;

describe('Function imports', function () {
    it('deduplicates the same function and keeps ambiguity persistent', function () {
        $first    = new BuiltinFunctionBinding('math', 'abs');
        $second   = new BuiltinFunctionBinding('math', 'round');
        $import   = new ImportedCallable($first, true);
        $conflict = $import->withStarUse($second);

        expect($import->withStarUse($first))->toBe($import)
            ->and($import->resolve('value', ModuleMemberKind::Function))->toBe($first)
            ->and($conflict->withStarUse($first))->toBe($conflict)
            ->and($conflict->withStarUse($second))->toBe($conflict)
            ->and(fn() => $conflict->resolve('value', ModuleMemberKind::Function))->toThrow(
                ModuleResolutionException::class,
                'multiple global modules',
            );
    });

    it('preserves legacy replacement and local user priority', function () {
        $scope  = new Scope();
        $first  = new BuiltinFunctionBinding('math', 'abs');
        $second = new BuiltinFunctionBinding('math', 'round');

        $scope->importModuleFunction('value', $first);
        $scope->importModuleFunction('value', $second);
        expect(fn() => $scope->findImportedBuiltinFunction('value'))->toThrow(
            ModuleResolutionException::class,
        );

        $scope->importBuiltinFunction('value', $second);
        $scope->importModuleFunction('value', $first);
        expect($scope->findImportedBuiltinFunction('value'))->toBe($second);

        $scope->defineFunction(
            'value',
            [],
            [],
            line: 9,
        );
        expect($scope->findFunction('value')?->line())->toBe(9);
    });

    it(
        'keeps imported user definitions outside owned exports and returns a detached projection',
        function () {
            $scope = new Scope();

            $definition = new CallableDefinition(
                [],
                [],
                new Scope(),
                7,
            );

            $scope->importModuleFunction('some_name', $definition);
            $scope->importModuleFunction('some-name', $definition);
            expect($scope->findFunction('some-name')?->definition)->toBe($definition)
                ->and($scope->getFunction('some-name'))->toBe($definition)
                ->and($scope->hasFunction('some-name'))->toBeTrue()
                ->and($scope->getModuleFunctions())->toBe([])
                ->and($scope->getFunctions())->toBe(['some-name' => $definition])
                ->and($scope->findImportedBuiltinFunction('some-name'))->toBeNull();

            $projection = $scope->getFunctions();
            unset($projection['some-name']);
            expect($scope->getFunctions())->toBe(['some-name' => $definition]);
        },
    );

    it('captures unresolved conflicts without rejecting unused imports', function () {
        $scope = new Scope();
        $scope->importModuleFunction('same', new CallableDefinition([], [], new Scope(), 1));
        $scope->importModuleFunction('same', new BuiltinFunctionBinding('math', 'abs'));

        $target   = new Scope();
        $captured = $scope->captureCallableImports($target);
        expect($captured->getParent())->toBe($target)
            ->and($scope->getFunctions())->toBe([])
            ->and(fn() => $captured->findFunction('same'))->toThrow(
                ModuleResolutionException::class,
            );

        $target->defineFunction(
            'same',
            [],
            [],
            line: 11,
        );
        expect($captured->findFunction('same')?->line())->toBe(11)
            ->and((new Scope())->captureCallableImports($target))->toBe($target);
    });

    it(
        'validates forwarded identities without confusing an owned override with an earlier forward',
        function () {
            $first = new Scope();
            $first->defineFunction(
                'same',
                [],
                [],
            );

            $second = new Scope();
            $second->defineFunction(
                'same',
                [],
                [],
            );

            $target = new Scope();
            $target->trackForwardedFunction(
                'same',
                $first,
                'same',
            );
            $target->defineFunction(
                'same',
                [],
                [],
            );

            $registry = new FunctionRegistry();
            $rule     = new ModuleForwardRule();

            $registry->validateFunctionForward(
                $first,
                $target,
                $rule,
            );

            expect(fn() => $registry->validateFunctionForward($second, $target, $rule))
                ->toThrow(ModuleResolutionException::class, 'Two forwarded modules');
        },
    );

    it('filters prefixed exports before resolving their bindings', function () {
        $scope = new Scope();
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('math'));

        $registry = new FunctionRegistry();

        expect($registry->moduleFunctionExports($scope, new ModuleForwardRule('m-', 'show', [
            'm-abs',
        ])), )
            ->toBe(
                ['m-abs' => $registry->resolveForwardedBuiltinFunctionBinding('math', 'abs')],
            )
            ->and($registry->moduleFunctionBindings('missing'))->toBe([]);
    });

    it('rejects conflicting descriptors through the public export query', function () {
        $scope = new Scope();
        $scope->addForwardedBuiltin(
            new ForwardedBuiltinModule('list', [new ModuleForwardRule('', 'show', ['index'])]),
        );
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('string', [
            new ModuleForwardRule(
                '',
                'show',
                ['index'],
            ),
        ]), );

        expect(fn() => (new FunctionRegistry())->forwardedFunctionBindings($scope))
            ->toThrow(ModuleResolutionException::class, 'Two forwarded modules');
    });

    it(
        'rejects conflicting direct star registrations before selecting a global implementation',
        function () {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:list', '*');
            $registry->registerUse('sass:string', '*');

            expect(fn() => $registry->resolveBuiltinFunctionBinding('index'))
                ->toThrow(ModuleResolutionException::class, 'multiple global modules');
        },
    );

    it('validates conflicting incoming descriptors even without earlier forwards', function () {
        $source = new Scope();
        $source->addForwardedBuiltin(
            new ForwardedBuiltinModule('list', [new ModuleForwardRule('', 'show', ['index'])]),
        );
        $source->addForwardedBuiltin(new ForwardedBuiltinModule('string', [
            new ModuleForwardRule(
                '',
                'show',
                ['index'],
            ),
        ]), );

        $target = new Scope();

        expect($target->hasForwardedFunctionSources())->toBeFalse()
            ->and($source->hasForwardedFunctionSources())->toBeTrue()
            ->and(fn() => (new FunctionRegistry())->validateFunctionForward(
                $source,
                $target,
                new ModuleForwardRule(),
            ), )
            ->toThrow(ModuleResolutionException::class, 'index');
    });

    it('checks incoming conflicts before collisions with the target', function () {
        $source = new Scope();
        $source->defineFunction(
            'owned',
            [],
            [],
        );
        $source->addForwardedBuiltin(
            new ForwardedBuiltinModule('list', [new ModuleForwardRule('', 'show', ['index'])]),
        );
        $source->addForwardedBuiltin(new ForwardedBuiltinModule('string', [
            new ModuleForwardRule(
                '',
                'show',
                ['index'],
            ),
        ]), );

        $previous = new Scope();
        $previous->defineFunction(
            'owned',
            [],
            [],
        );

        $target = new Scope();
        $target->trackForwardedFunction(
            'owned',
            $previous,
            'owned',
        );

        expect(fn() => (new FunctionRegistry())->validateFunctionForward(
            $source,
            $target,
            new ModuleForwardRule(),
        ), )
            ->toThrow(ModuleResolutionException::class, 'index');
    });

    it('deduplicates builtin origins through independent prefixed descriptors', function () {
        $rule = new ModuleForwardRule(
            'm_',
            'show',
            ['m-abs'],
        );

        $source = new Scope();
        $source->addForwardedBuiltin(new ForwardedBuiltinModule('math', [$rule]));
        $source->addForwardedBuiltin(new ForwardedBuiltinModule('math', [$rule]));

        $target = new Scope();
        $target->addForwardedBuiltin(
            new ForwardedBuiltinModule('math', [new ModuleForwardRule('m-')]),
        );

        $registry = new FunctionRegistry();
        $registry->validateFunctionForward(
            $source,
            $target,
            new ModuleForwardRule(),
        );

        expect($registry->moduleFunctionExports($source))
            ->toBe(['m-abs' => $registry->resolveForwardedFunctionBinding($target, 'm_abs')]);
    });

    it(
        'compares user and builtin origins while retaining an owned source override',
        function () {
            $source = new Scope();
            $source->addForwardedBuiltin(new ForwardedBuiltinModule('math'));
            $source->defineFunction(
                'abs',
                [],
                [],
            );

            $target = new Scope();
            $target->trackForwardedFunction(
                'abs',
                $source,
                'abs',
            );

            $registry = new FunctionRegistry();
            $registry->validateFunctionForward(
                $source,
                $target,
                new ModuleForwardRule(
                    '',
                    'show',
                    ['abs'],
                ),
            );

            expect($registry->moduleFunctionExports($source, new ModuleForwardRule('', 'show', [
                'abs',
            ])), )
                ->toBe(['abs' => $source->getFunction('abs')]);

            $builtin = new Scope();
            $builtin->addForwardedBuiltin(new ForwardedBuiltinModule('math'));

            expect(fn() => $registry->validateFunctionForward(
                $builtin,
                $target,
                new ModuleForwardRule(
                    '',
                    'show',
                    ['abs'],
                ),
            ), )
                ->toThrow(ModuleResolutionException::class, 'abs');

            $target = new Scope();
            $target->addForwardedBuiltin(new ForwardedBuiltinModule('math'));

            expect(fn() => $registry->validateFunctionForward(
                $source,
                $target,
                new ModuleForwardRule(
                    '',
                    'show',
                    ['abs'],
                ),
            ), )
                ->toThrow(ModuleResolutionException::class, 'abs');
        },
    );

    it('applies outer visibility before comparing builtin origins', function () {
        $source = new Scope();
        $source->addForwardedBuiltin(
            new ForwardedBuiltinModule('list', [new ModuleForwardRule('', 'show', ['index'])]),
        );

        $target = new Scope();
        $target->addForwardedBuiltin(new ForwardedBuiltinModule('string'));

        $registry = new FunctionRegistry();
        $registry->validateFunctionForward(
            $source,
            $target,
            new ModuleForwardRule(
                '',
                'hide',
                ['index'],
            ),
        );
        $registry->validateFunctionForward(
            $source,
            $target,
            new ModuleForwardRule('list-'),
        );

        expect(fn() => $registry->validateFunctionForward(
            $source,
            $target,
            new ModuleForwardRule(),
        ), )
            ->toThrow(ModuleResolutionException::class, 'index');
    });

    it('skips absent modules and members when looking up forwarded origins', function () {
        $scope = new Scope();
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('missing'));
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule('math'));

        $registry = new FunctionRegistry();

        expect($registry->resolveForwardedFunctionBinding($scope, 'missing'))->toBeNull()
            ->and($registry->resolveForwardedFunctionBinding($scope, 'abs'))
            ->toBe($registry->resolveForwardedBuiltinFunctionBinding('math', 'abs'));
    });
});
