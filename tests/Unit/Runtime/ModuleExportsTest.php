<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassNumber;

describe('Module export access', function () {
    it(
        'excludes imports, private names and parent bindings while retaining lexical access',
        function () {
            $parent = new Scope();
            $parent->setVariableLocal('parent', new SassNumber(1));
            $parent->defineFunction(
                'parent',
                [],
                [],
            );
            $parent->defineMixin(
                'parent',
                [],
                [],
            );
            $module = new Scope($parent);

            foreach (['owned', 'borrowed', '_secret'] as $name) {
                $module->setVariableLocal($name, new SassNumber(3));
                $module->defineFunction(
                    $name,
                    [],
                    [],
                    line: 7,
                );
                $module->defineMixin(
                    $name,
                    [],
                    [],
                    line: 11,
                );
            }

            foreach (ModuleMemberKind::cases() as $kind) {
                $module->markImportedMember('borrowed', $kind);
            }

            expect($module->getModuleVariables())->toBe(
                ['owned' => $module->getVariable('owned')],
            )
                ->and($module->getModuleFunctions())->toBe(
                    ['owned' => $module->getFunction('owned')],
                )
                ->and($module->getModuleMixins())->toBe(
                    ['owned' => $module->getMixin('owned')],
                );

            foreach (['borrowed', '_secret', '-secret', 'parent', 'missing'] as $name) {
                expect($module->findModuleVariableEntry($name))->toBeNull()
                    ->and($module->findModuleFunction($name))->toBeNull()
                    ->and($module->findModuleMixin($name))->toBeNull();
            }

            foreach (['borrowed', '_secret', 'parent'] as $name) {
                expect($module->hasVariable($name))->toBeTrue()
                    ->and($module->findFunction($name))->not->toBeNull()
                    ->and($module->findMixin($name))->not->toBeNull();
            }

            expect($module->findModuleFunction('owned')?->closureScope)->toBe($module)
                ->and($module->findModuleFunction('owned')?->line)->toBe(7)
                ->and($module->findModuleMixin('owned')?->line)->toBe(11)
                ->and((new Scope())->getModuleFunctions())->toBe([])
                ->and((new Scope())->getModuleMixins())->toBe([]);
        },
    );

    it(
        'follows live forwarded callable definitions without introducing lexical bindings',
        function () {
            $origin = new Scope();
            $origin->defineFunction(
                'some_value',
                [],
                [],
                line: 4,
            );
            $origin->defineMixin(
                'some_value',
                [],
                [],
                line: 5,
            );
            $firstFunction = $origin->getFunction('some-value');
            $firstMixin = $origin->getMixin('some-value');
            $middle = new Scope();
            $middle->trackForwardedFunction(
                'ui-value',
                $origin,
                'some_value',
            );
            $middle->trackForwardedMixin(
                'ui-value',
                $origin,
                'some_value',
            );
            $exports = new Scope();
            $exports->trackForwardedFunction(
                'brand_value',
                $middle,
                'ui-value',
            );
            $exports->trackForwardedMixin(
                'brand_value',
                $middle,
                'ui-value',
            );

            expect($exports->findModuleFunction('brand-value'))->toBe($firstFunction)
                ->and($exports->findModuleMixin('brand-value'))->toBe($firstMixin)
                ->and($exports->hasFunction('brand_value'))->toBeFalse()
                ->and($exports->hasMixin('brand_value'))->toBeFalse()
                ->and($exports->getFunctions())->not->toHaveKey('brand-value')
                ->and($exports->getMixins())->not->toHaveKey('brand-value');

            $origin->defineFunction(
                'some-value',
                [],
                [],
                line: 9,
            );
            $origin->defineMixin(
                'some-value',
                [],
                [],
                line: 10,
            );

            expect($exports->getModuleFunctions())->toBe(
                ['brand-value' => $origin->getFunction('some-value')],
            )
                ->and($exports->getModuleMixins())->toBe(
                    ['brand-value' => $origin->getMixin('some-value')],
                )
                ->and($firstFunction->line)->toBe(4)
                ->and($firstMixin->line)->toBe(5)
                ->and($firstFunction->closureScope)->toBe($origin);

            $local = new CallableDefinition(
                [],
                [],
                $exports,
                12,
            );
            $exports->setFunction('brand-value', $local);
            $exports->setMixin('brand-value', $local);

            foreach ([ModuleMemberKind::Function, ModuleMemberKind::Mixin] as $kind) {
                $exports->markImportedMember('brand-value', $kind);
            }

            expect($exports->getFunction('brand-value'))->toBe($local)
                ->and($exports->getMixin('brand-value'))->toBe($local)
                ->and($exports->findModuleFunction('brand-value'))->toBe(
                    $origin->getFunction('some-value'),
                )
                ->and($exports->findModuleMixin('brand-value'))->toBe(
                    $origin->getMixin('some-value'),
                )
                ->and($exports->getModuleFunctions()['brand-value'])->not->toBe($local)
                ->and($exports->getModuleMixins()['brand-value'])->not->toBe($local);

            $exports->setFunction('brand-value', $local);
            $exports->setMixin('brand-value', $local);

            expect($exports->findModuleFunction('brand-value'))->toBe($local)
                ->and($exports->findModuleMixin('brand-value'))->toBe($local)
                ->and($exports->getModuleFunctions()['brand-value'])->toBe($local)
                ->and($exports->getModuleMixins()['brand-value'])->toBe($local);
        },
    );

    it('omits private aliases and unresolved callable origins', function () {
        $origin = new Scope();
        $origin->defineFunction(
            'visible',
            [],
            [],
        );
        $origin->defineMixin(
            'visible',
            [],
            [],
        );
        $exports = new Scope();
        $exports->trackForwardedFunction(
            '_hidden',
            $origin,
            'visible',
        );
        $exports->trackForwardedMixin(
            '_hidden',
            $origin,
            'visible',
        );
        $exports->trackForwardedFunction(
            'missing',
            $origin,
            'missing',
        );
        $exports->trackForwardedMixin(
            'missing',
            $origin,
            'missing',
        );

        expect($exports->getModuleFunctions())->toBe([])
            ->and($exports->getModuleMixins())->toBe([])
            ->and($exports->findModuleFunction('missing'))->toBeNull()
            ->and($exports->findModuleMixin('missing'))->toBeNull();
    });

    it('reads and assigns the forwarded variable behind a lexical star import', function () {
        $origin = new Scope();
        $value = new SassNumber(7);
        $origin->setVariableLocal('value', $value);
        $exports = new Scope();
        $local = new SassNumber(3);
        $exports->setVariableLocal('value', $local);
        $exports->trackImportedVariable(
            'value',
            new Scope(),
            'value',
        );
        $exports->markImportedMember('value', ModuleMemberKind::Variable);

        expect($exports->findModuleVariableAssignmentTarget('value'))->toBeNull();

        $exports->trackForwardedVariable(
            'value',
            $origin,
            'value',
        );

        expect($exports->getVariable('value'))->toBe($local)
            ->and($exports->findModuleVariableEntry('value')?->value)->toBe($value)
            ->and($exports->getModuleVariables())->toBe(['value' => $value])
            ->and($exports->findModuleVariableAssignmentTarget('value'))->toBe(
                ['scope' => $origin, 'name' => 'value'],
            );
    });
});
