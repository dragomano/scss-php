<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Values\SassNumber;

describe('Module member origins', function () {
    it(
        'tracks imports independently in the three normalized Sass namespaces',
        function (ModuleMemberKind $kind) {
            $scope = new Scope();
            $scope->markImportedMember('some_value', $kind);

            foreach (ModuleMemberKind::cases() as $queriedKind) {
                expect($scope->isImportedMember('some-value', $queriedKind))->toBe(
                    $queriedKind === $kind,
                )
                    ->and($scope->isImportedMember('Some-value', $queriedKind))->toBeFalse()
                    ->and($scope->isImportedMember('missing', $queriedKind))->toBeFalse();
            }

            expect((new Scope($scope))->isImportedMember('some-value', $kind))->toBeFalse();
        },
    )->with(ModuleMemberKind::cases());

    it(
        'exports owned members even when another namespace imported the same name',
        function (ModuleMemberKind $kind) {
            $source = new Scope();
            $value  = new SassNumber(3);

            $source->setVariableLocal('shared_name', $value);
            $source->defineFunction(
                'shared-name',
                [],
                [],
                line: 7,
            );
            $source->defineMixin(
                'shared-name',
                [],
                [],
                line: 11,
            );
            $source->markImportedMember('shared_name', $kind);

            $exports = new Scope();

            (new ModuleExportMerger())->merge(
                $source,
                $exports,
                'brand-',
            );

            expect($exports->findModuleVariableEntry('brand-shared-name')?->value)
                ->toBe($kind === ModuleMemberKind::Variable ? null : $value)
                ->and($exports->findModuleFunction('brand-shared-name') !== null)->toBe(
                    $kind !== ModuleMemberKind::Function,
                )
                ->and($exports->findModuleMixin('brand-shared-name') !== null)->toBe(
                    $kind !== ModuleMemberKind::Mixin,
                );

            if ($kind !== ModuleMemberKind::Function) {
                expect($exports->findModuleFunction('brand-shared-name'))->toBe(
                    $source->getFunction('shared-name'),
                );
            }

            if ($kind !== ModuleMemberKind::Mixin) {
                expect($exports->findModuleMixin('brand-shared-name'))->toBe(
                    $source->getMixin('shared-name'),
                );
            }
        },
    )->with(ModuleMemberKind::cases());

    it(
        'clears only the replaced callable origin in the actual target scope',
        function (bool $global, bool $mixin) {
            $root  = new Scope();
            $child = new Scope($root);

            foreach ([$root, $child] as $scope) {
                foreach (ModuleMemberKind::cases() as $kind) {
                    $scope->markImportedMember('same_name', $kind);
                }
            }

            $target     = $global ? $root : $child;
            $other      = $global ? $child : $root;
            $kind       = $mixin ? ModuleMemberKind::Mixin : ModuleMemberKind::Function;
            $definition = new CallableDefinition(
                [],
                [],
                $root,
                8,
            );

            if ($mixin) {
                $child->setMixin(
                    'same-name',
                    $definition,
                    $global,
                );

                expect($target->getMixin('same_name'))->toBe($definition);
            } else {
                $child->setFunction(
                    'same-name',
                    $definition,
                    $global,
                );

                expect($target->getFunction('same_name'))->toBe($definition);
            }

            foreach (ModuleMemberKind::cases() as $queriedKind) {
                expect($target->isImportedMember('same-name', $queriedKind))->toBe(
                    $queriedKind !== $kind,
                )
                    ->and($other->isImportedMember('same_name', $queriedKind))->toBeTrue();
            }
        },
    )->with([[false, false], [false, true], [true, false], [true, true]]);

    it('keeps the imported-variable origin when assigning its current value', function () {
        $scope = new Scope();
        $scope->markImportedMember('value', ModuleMemberKind::Variable);
        $scope->setVariableLocal('value', new SassNumber(0));

        expect($scope->isImportedMember('value', ModuleMemberKind::Variable))->toBeTrue();
    });
});
