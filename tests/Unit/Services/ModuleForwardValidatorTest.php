<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\ModuleForwardValidator;
use Bugo\SCSS\Values\SassNumber;

describe('Forward member validation', function () {
    it('compares variable storage origins instead of equal or shared values', function () {
        $value = new SassNumber(1);
        $first = new Scope();
        $second = new Scope();
        $first->setVariableLocal('some_name', $value);
        $second->setVariableLocal('some-name', $value);
        $target = new Scope();
        $target->trackForwardedVariable(
            'some-name',
            $first,
            'some_name',
        );
        $validator = new ModuleForwardValidator(new FunctionRegistry());
        $validator->validate(
            $first,
            $target,
            new ModuleForwardRule(),
        );

        expect(fn() => $validator->validate($second, $target, new ModuleForwardRule()))
            ->toThrow(ModuleResolutionException::class, 'variable named $some-name');
    });

    it(
        'preserves one variable origin through aliases and later value replacement',
        function () {
            $origin = new Scope();
            $origin->setVariableLocal('value', new SassNumber(1));
            $source = new Scope();
            $source->trackForwardedVariable(
                'alias',
                $origin,
                'value',
            );
            $target = new Scope();
            $target->trackForwardedVariable(
                'alias',
                $origin,
                'value',
            );
            $origin->setVariableLocal('value', new SassNumber(2));
            (new ModuleForwardValidator(new FunctionRegistry()))->validate(
                $source,
                $target,
                new ModuleForwardRule(),
            );

            expect($source->getModuleVariableOrigins())->toBe(
                ['alias' => ['scope' => $origin, 'name' => 'value']],
            );
        },
    );

    it(
        'does not confuse a local target override with a previous variable forward',
        function () {
            $first = new Scope();
            $first->setVariableLocal('value', new SassNumber(1));
            $second = new Scope();
            $second->setVariableLocal('value', new SassNumber(2));
            $target = new Scope();
            $target->trackForwardedVariable(
                'value',
                $first,
                'value',
            );
            $target->setVariableLocal('value', new SassNumber(3));
            $validator = new ModuleForwardValidator(new FunctionRegistry());
            $validator->validate(
                $first,
                $target,
                new ModuleForwardRule(),
            );

            expect(fn() => $validator->validate($second, $target, new ModuleForwardRule()))
                ->toThrow(ModuleResolutionException::class, 'variable named $value');
        },
    );

    it('preserves an upstream export identity behind a local lexical variable', function () {
        $origin = new Scope();
        $origin->setVariableLocal('value', new SassNumber(1));
        $source = new Scope();
        $source->trackForwardedVariable(
            'value',
            $origin,
            'value',
        );
        $source->setVariableLocal('value', new SassNumber(2));

        expect($source->getModuleVariableOrigins())->toBe(
            ['value' => ['scope' => $origin, 'name' => 'value']],
        );
        $source->trackImportedVariable(
            'value',
            $origin,
            'value',
        );
        expect($source->findModuleVariableOrigin('value'))->toBe(
            ['scope' => $source, 'name' => 'value'],
        );
    });

    it('reads raw binding metadata without computing it and filters nonexports', function () {
        $source = new Scope();
        $raw = new FunctionNode('unresolved', []);
        $source->setVariableExpression('value', $raw);
        $source->setVariableExpression('_private', $raw);
        $source->setVariableExpression('borrowed', $raw);
        $source->markImportedMember('borrowed', ModuleMemberKind::Variable);
        $source->trackForwardedVariable(
            'missing',
            new Scope(),
            'absent',
        );
        $target = new Scope();
        (new ModuleForwardValidator(new FunctionRegistry()))->validate(
            $source,
            $target,
            new ModuleForwardRule(
                'v-',
                'show',
                ['$v-value'],
            ),
        );

        expect($source->getModuleVariableOrigins())->toBe(
            ['value' => ['scope' => $source, 'name' => 'value']],
        )
            ->and($source->findModuleVariableOrigin('_private'))->toBeNull()
            ->and($source->findVariableBinding('value')?->expression)->toBe($raw);
    });

    it(
        'rejects user and builtin mixin collisions even with a local target shadow',
        function () {
            $source = new Scope();
            $source->defineMixin(
                'apply',
                [],
                [],
            );
            $target = new Scope();
            $target->addForwardedBuiltin(new ForwardedBuiltinModule('meta'));
            $target->defineMixin(
                'apply',
                [],
                [],
            );

            expect(fn() => (new ModuleForwardValidator(new FunctionRegistry()))->validate(
                $source,
                $target,
                new ModuleForwardRule(),
            ), )
                ->toThrow(ModuleResolutionException::class, 'mixin named apply');
        },
    );

    it(
        'deduplicates user and builtin mixins with the same implementation identity',
        function () {
            $source = new Scope();
            $source->defineMixin(
                'paint',
                [],
                [],
            );
            $source->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
                new ModuleForwardRule(
                    '',
                    'show',
                    ['apply'],
                ),
            ]), );
            $target = new Scope();
            $target->trackForwardedMixin(
                'paint',
                $source,
                'paint',
            );
            $target->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
                new ModuleForwardRule(
                    '',
                    'show',
                    ['apply'],
                ),
            ]), );
            (new ModuleForwardValidator(new FunctionRegistry()))->validate(
                $source,
                $target,
                new ModuleForwardRule(),
            );

            expect($target->findForwardedMixin('paint'))->toBe($source->getMixin('paint'));
        },
    );

    it(
        'validates conflicting builtin descriptors before comparing an empty target',
        function () {
            $source = new Scope();
            $source->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
                new ModuleForwardRule(
                    '',
                    'show',
                    ['load-css'],
                ),
            ]), );
            $source->addForwardedBuiltin(new ForwardedBuiltinModule('meta', [
                new ModuleForwardRule(
                    'load-',
                    'show',
                    ['load-css'],
                ),
            ]), );

            expect(fn() => (new ModuleForwardValidator(new FunctionRegistry()))->validate(
                $source,
                new Scope(),
                new ModuleForwardRule(),
            ), )
                ->toThrow(ModuleResolutionException::class, 'mixin named load-css');
        },
    );
});
