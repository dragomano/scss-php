<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ImportedCallable;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;

describe('Mixin imports', function () {
    it(
        'deduplicates identical bindings and keeps star ambiguity until legacy replacement',
        function () {
            $scope = new Scope();
            $scope->importModuleMixin('some_name', BuiltinMixinBinding::Apply);
            $scope->importModuleMixin('some-name', BuiltinMixinBinding::Apply);
            expect($scope->findImportedBuiltinMixin('some-name'))->toBe(
                BuiltinMixinBinding::Apply,
            );
            $scope->importModuleMixin('some-name', BuiltinMixinBinding::LoadCss);
            $scope->importModuleMixin('some-name', BuiltinMixinBinding::Apply);

            expect(fn() => $scope->findImportedBuiltinMixin('some-name'))
                ->toThrow(
                    ModuleResolutionException::class,
                    "Mixin 'some-name' is available from multiple global modules.",
                );
            $scope->importBuiltinMixin('some-name', BuiltinMixinBinding::LoadCss);
            $scope->importModuleMixin('some-name', BuiltinMixinBinding::Apply);
            expect($scope->findImportedBuiltinMixin('some-name'))->toBe(
                BuiltinMixinBinding::LoadCss,
            );
        },
    );

    it(
        'keeps borrowed user definitions outside owned exports and returns a detached projection',
        function () {
            $scope = new Scope();
            $definition = new CallableDefinition(
                [],
                [],
                new Scope(),
                7,
            );
            $scope->importModuleMixin('some_name', $definition);
            $scope->importModuleMixin('some-name', $definition);
            expect($scope->getMixin('some-name'))->toBe($definition)
                ->and($scope->findMixin('some-name')?->definition)->toBe($definition)
                ->and($scope->hasMixin('some-name'))->toBeTrue()
                ->and($scope->getModuleMixins())->toBe([])
                ->and($scope->getMixins())->toBe(['some-name' => $definition])
                ->and($scope->findImportedBuiltinMixin('some-name'))->toBeNull();
            $projection = $scope->getMixins();
            unset($projection['some-name']);
            expect($scope->getMixins())->toBe(['some-name' => $definition]);
        },
    );

    it('captures unresolved user and builtin ambiguity without executing it', function () {
        $source = new Scope();
        $source->importModuleMixin('same', new CallableDefinition([], [], new Scope(), 1));
        $source->importModuleMixin('same', BuiltinMixinBinding::Apply);
        $target = new Scope();
        $captured = $source->captureCallableImports($target);

        expect($captured->getParent())->toBe($target)
            ->and($source->getMixins())->toBe([])
            ->and(fn() => $captured->findMixin('same'))->toThrow(
                ModuleResolutionException::class,
            );
        $target->defineMixin(
            'same',
            [],
            [],
            line: 9,
        );
        expect($captured->getMixin('same')->line)->toBe(9);
    });

    it('keeps ambiguity when the first competing import is a builtin mixin', function () {
        $scope = new Scope();
        $scope->importModuleMixin('apply', BuiltinMixinBinding::Apply);
        $scope->importModuleMixin('apply', new CallableDefinition([], [], new Scope(), 2));

        expect(fn() => $scope->hasMixin('apply'))->toThrow(ModuleResolutionException::class)
            ->and(fn() => $scope->getMixin('apply'))->toThrow(ModuleResolutionException::class);
        $scope->defineMixin(
            'apply',
            [],
            [],
            line: 11,
        );
        expect($scope->getMixin('apply')->line)->toBe(11);
    });

    it('uses the same immutable import policy with a mixin diagnostic namespace', function () {
        $first = new ImportedCallable(BuiltinMixinBinding::Apply, true);
        $conflict = $first->withStarUse(BuiltinMixinBinding::LoadCss);

        expect($first->withStarUse(BuiltinMixinBinding::Apply))->toBe($first)
            ->and($first->resolve('value', ModuleMemberKind::Mixin))->toBe(
                BuiltinMixinBinding::Apply,
            )
            ->and($conflict->withStarUse(BuiltinMixinBinding::Apply))->toBe($conflict)
            ->and(fn() => $conflict->resolve('value', ModuleMemberKind::Mixin))
            ->toThrow(ModuleResolutionException::class, "Mixin 'value'");
    });
});
