<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\ConfigurationIdentity;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;

describe('Builtin mixin bindings', function () {
    it(
        'preserves intrinsic identity through direct alias and exported references',
        function (BuiltinMixinBinding $binding) {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:meta', 'meta');
            $registry->registerUse('sass:meta', 'tools');

            $module     = new SassMetaModule();
            $context    = new BuiltinCallContext(new Environment(), $registry);
            $references = [];

            foreach ([
                new SassString('meta'),
                new SassString('tools'),
                new SassModule(builtinName: 'meta'),
            ] as $moduleName) {
                $reference = $module->call(
                    'get-mixin',
                    [new SassString($binding->value)],
                    ['module' => $moduleName],
                    $context,
                );
                expect($reference)->toBeInstanceOf(SassMixin::class);
                /** @var SassMixin $reference */
                expect($reference->builtinBinding)->toBe($binding)
                    ->and($reference->lockedDefinition)->toBeNull();
                $references[] = $reference;
            }

            $exports = $module->call(
                'module-mixins',
                [new SassString('tools')],
                [],
                $context,
            );

            expect($exports)->toBeInstanceOf(SassMap::class);

            /** @var SassMap $exports */
            foreach ($exports->pairs as $pair) {
                if (
                    $pair['key'] instanceof SassString
                    && $pair['key']->value === $binding->value
                ) {
                    $references[] = $pair['value'];
                }
            }

            expect($references)->toHaveCount(4);

            $registry->bindModules(new BuiltinModuleBindings());
            foreach ($references as $value) {
                expect($value)->toBeInstanceOf(SassMixin::class);
                /** @var SassMixin $value */
                expect($value->builtinBinding)->toBe($binding)
                    ->and($module->call('accepts-content', [$value], []))->toEqual(
                        SassBoolean::fromBool($binding === BuiltinMixinBinding::Apply),
                    )
                    ->and((new ValueSerializer())->serialize($value))->toBe(
                        'get-mixin("' . $binding->value . '")',
                    );
                foreach (EqualityProfile::cases() as $profile) {
                    expect(ValueEquality::equals(
                        $value,
                        new SassMixin(
                            'unrelated.display',
                            builtinBinding: $binding,
                        ),
                        $profile,
                    ), )->toBeTrue();
                }
            }
        },
    )->with(BuiltinMixinBinding::cases());

    it(
        'normalizes builtin member names while retaining the declared reference name',
        function () {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:meta', 'tools');

            $module    = new SassMetaModule();
            $reference = $module->call(
                'get-mixin',
                [new SassString('load_css')],
                ['module' => new SassString('tools')],
                new BuiltinCallContext(new Environment(), $registry),
            );

            expect($reference)->toBeInstanceOf(SassMixin::class);
            /** @var SassMixin $reference */
            expect($reference->name)->toBe('tools.load_css')
                ->and($reference->builtinBinding)->toBe(BuiltinMixinBinding::LoadCss);
        },
    );

    it(
        'distinguishes intrinsic kinds and unbound names in all equality profiles',
        function (BuiltinMixinBinding $binding) {
            $one     = new SassMixin('same', builtinBinding: $binding);
            $alias   = new SassMixin('other', builtinBinding: $binding);
            $unbound = new SassMixin('same');
            $other   = new SassMixin(
                'same',
                builtinBinding: $binding === BuiltinMixinBinding::Apply ? BuiltinMixinBinding::LoadCss : BuiltinMixinBinding::Apply,
            );

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($one, $alias, $profile))->toBeTrue()
                    ->and(ValueEquality::equals($one, $unbound, $profile))->toBeFalse()
                    ->and(ValueEquality::equals($unbound, $one, $profile))->toBeFalse()
                    ->and(ValueEquality::equals($one, $other, $profile))->toBeFalse();
            }

            $stored = new SassString('found');
            expect((new SassList([$one]))->indexOf($alias))->toBe(1)
                ->and((new SassMap([['key' => $one, 'value' => $stored]]))->get($alias))->toBe(
                    $stored,
                );
        },
    )->with(BuiltinMixinBinding::cases());

    it(
        'keeps locked user definitions ahead of intrinsic metadata and module aliases',
        function () {
            $scope = new Scope();
            $scope->defineMixin(
                'apply',
                [],
                [],
            );

            $definition = $scope->getMixin('apply');

            $env = new Environment();
            $env->getCurrentScope()->addModule('tools', $scope);

            $registry = new FunctionRegistry();
            $registry->registerUse('sass:meta', 'tools');

            $module    = new SassMetaModule();
            $reference = $module->call(
                'get-mixin',
                [new SassString('apply')],
                ['module' => new SassString('tools')],
                new BuiltinCallContext($env, $registry),
            );

            expect($reference)->toBeInstanceOf(SassMixin::class);
            /** @var SassMixin $reference */
            expect($reference->lockedDefinition)->toBe($definition)
                ->and($reference->builtinBinding)->toBeNull()
                ->and($module->call('accepts-content', [$reference], []))->toEqual(
                    SassBoolean::fromBool(false),
                );

            $tagged = new SassMixin(
                'meta.apply',
                $definition,
                BuiltinMixinBinding::Apply,
            );
            expect($module->call('accepts-content', [$tagged], []))->toEqual(
                SassBoolean::fromBool(false),
            );
            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals(
                    new SassMixin(
                        'one',
                        $definition,
                        BuiltinMixinBinding::Apply,
                    ),
                    new SassMixin(
                        'two',
                        $definition,
                        BuiltinMixinBinding::Css,
                    ),
                    $profile,
                ), )->toBeTrue()
                    ->and(ValueEquality::equals(
                        new SassMixin('same', $definition),
                        new SassMixin(
                            'same',
                            builtinBinding: BuiltinMixinBinding::Apply,
                        ),
                        $profile,
                    ), )->toBeFalse();
            }
        },
    );

    it(
        'keeps unbound name queries in the caller scope without assigning intrinsic identity',
        function (bool $stringReference) {
            $module    = new SassMetaModule();
            $env       = new Environment();
            $context   = new BuiltinCallContext($env);
            $reference = $stringReference ? new SassString('meta.apply') : new SassMixin(
                'meta.apply',
            );

            expect($module->call('accepts-content', [$reference], [], $context))->toEqual(
                SassBoolean::fromBool(true),
            );

            $scope = new Scope();
            $scope->defineMixin(
                'apply',
                [],
                [],
            );

            $env->getCurrentScope()->addModule('meta', $scope);

            expect($module->call('accepts-content', [$reference], [], $context))->toEqual(
                SassBoolean::fromBool(false),
            )
                ->and($module->call(
                    'accepts-content',
                    [
                        new SassMixin('meta.apply', builtinBinding: BuiltinMixinBinding::Apply),
                    ],
                    [],
                ), )->toEqual(SassBoolean::fromBool(true));
        },
    )->with([true, false]);

    it('includes intrinsic metadata in conservative configuration identity', function () {
        $identity = new ConfigurationIdentity();
        $values   = [new SassMixin('same')];

        foreach (BuiltinMixinBinding::cases() as $binding) {
            $values[] = new SassMixin('same', builtinBinding: $binding);
        }

        $keys = array_map(
            fn(SassMixin $value): string => $identity->key(['mixin' => $value]),
            $values,
        );

        expect(array_unique($keys))->toHaveCount(4)
            ->and($identity->key(['mixin' => new SassMixin(
                'same',
                builtinBinding: BuiltinMixinBinding::Apply,
            )]), )->toBe($keys[1]);
    });
});
