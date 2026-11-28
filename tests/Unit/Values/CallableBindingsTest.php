<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;

describe('Prepared callable and module bindings', function () {
    it(
        'retains a locked definition after redefinition and keeps its closure live',
        function () {
            $scope      = new Scope();
            $body       = new ReturnNode(new NumberNode(7));
            $definition = new CallableDefinition(
                [],
                [$body],
                $scope,
                3,
            );

            $scope->setFunction('saved', $definition);

            $function = new SassFunctionRef(
                'saved',
                'tools',
                $scope,
                $definition,
            );

            $scope->setFunction('saved', new CallableDefinition([], [], $scope, 9));
            $scope->setVariable('counter', new SassNumber(2));

            expect($function)->toBeInstanceOf(SassFunctionRef::class);

            /** @var SassFunctionRef $function */
            unset($scope, $definition);

            expect($function->name)->toBe('saved')
                ->and($function->module)->toBe('tools')
                ->and($function->css)->toBeFalse()
                ->and($function->lockedDefinition->body)->toBe([$body])
                ->and($function->lockedDefinition->line)->toBe(3)
                ->and($function->lockedDefinition->closureScope)->toBe($function->capturedScope)
                ->and($function->capturedScope->findFunction('saved')->definition)->not->toBe(
                    $function->lockedDefinition,
                )
                ->and(
                    $function->lockedDefinition->closureScope->getVariable('counter')->value,
                )->toBe(
                    2,
                );
        },
    );

    it('preserves a captured scope without inventing a locked definition', function () {
        $scope      = new Scope();
        $function   = new SassFunctionRef('saved', capturedScope: $scope);
        $definition = new CallableDefinition(
            [],
            [],
            $scope,
            4,
        );

        $scope->setFunction('saved', $definition);

        expect($function)->toBeInstanceOf(SassFunctionRef::class);

        /** @var SassFunctionRef $function */
        expect($function->capturedScope)->toBe($scope)
            ->and($function->lockedDefinition)->toBeNull()
            ->and($function->capturedScope->findFunction('saved')->definition)->toBe(
                $definition,
            );
    });

    it('preserves qualified mixin identity and the original closure', function () {
        $scope      = new Scope();
        $definition = new CallableDefinition(
            [],
            [],
            $scope,
            5,
        );
        $mixin      = new SassMixin('theme.button', $definition);

        expect($mixin)->toBeInstanceOf(SassMixin::class);

        /** @var SassMixin $mixin */
        expect($mixin->name)->toBe('theme.button')
            ->and($mixin->lockedDefinition)->toBe($definition)
            ->and($mixin->lockedDefinition->closureScope)->toBe($scope)
            ->and((new ValueSerializer())->serialize($mixin))->toBe('get-mixin("button")');
    });

    it('keeps module state live instead of copying its exports', function () {
        $scope = new Scope();
        $scope->setVariable('size', new SassNumber(1));

        $module = new SassModule($scope, 'math');

        $scope->setVariable('size', new SassNumber(2));

        $userModule = new SassModule($scope);

        expect($module)->toBeInstanceOf(SassModule::class)
            ->and($userModule)->toBeInstanceOf(SassModule::class);

        /** @var SassModule $module */
        /** @var SassModule $userModule */
        expect($module->scope)->toBe($scope)
            ->and($userModule->scope)->toBe($scope)
            ->and($module->builtinName)->toBe('math')
            ->and($userModule->builtinName)->toBeNull()
            ->and($userModule->scope->getVariable('size')->value)->toBe(2);
    });

    it('preserves css references and keywords inside a ready argument list', function () {
        $scope      = new Scope();
        $css        = new SassFunctionRef('tools.custom', css: true);
        $definition = new CallableDefinition(
            [],
            [],
            $scope,
            1,
        );

        $value = new SassArgumentList(
            [new SassMixin('tools.button', $definition)],
            keywords: [
                'callback' => $css,
                'module'   => new SassModule($scope),
            ],
        );

        expect($value)->toBeInstanceOf(SassArgumentList::class);

        /** @var SassArgumentList $value */
        expect($value->keywords['callback'])->toBeInstanceOf(SassFunctionRef::class);

        /** @var SassFunctionRef $callback */
        $callback = $value->keywords['callback'];
        expect($callback->css)->toBeTrue()
            ->and($callback->name)->toBe('tools.custom')
            ->and($callback->capturedScope)->toBeNull()
            ->and($callback->lockedDefinition)->toBeNull()
            ->and($value->items[0]->lockedDefinition)->toBe($definition)
            ->and($value->keywords['module']->scope)->toBe($scope);
    });

    it('keeps binding identity independent of output style and shortened names', function () {
        $function   = new SassFunctionRef(
            'one.two.callback',
            'module',
            css: true,
        );
        $mixin      = new SassMixin('one.two.button');
        $serializer = new ValueSerializer();

        foreach (Style::cases() as $style) {
            expect($serializer->serialize($function, $style))->toBe('get-function("callback")')
                ->and($serializer->serialize($mixin, $style))->toBe('get-mixin("button")');
        }

        expect($function->name)->toBe('one.two.callback')
            ->and($function->module)->toBe('module')
            ->and($function->css)->toBeTrue()
            ->and($mixin->name)->toBe('one.two.button');
    });

    it(
        'preserves a canonical builtin binding without changing its source name or namespace',
        function () {
            $registry  = new FunctionRegistry();
            $binding   = $registry->resolveBuiltinFunctionBinding('is-unitless', 'math');
            $value = new SassFunctionRef(
                'is_unitless',
                'original',
                builtinBinding: $binding,
            );

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class)
                ->and($value)->toBeInstanceOf(SassFunctionRef::class);

            /** @var SassFunctionRef $value */
            expect($value->builtinBinding)->toBe($binding)
                ->and($value->name)->toBe('is_unitless')
                ->and($value->module)->toBe('original')
                ->and((new ValueSerializer())->serialize($value))->toBe(
                    'get-function("is-unitless")',
                );
        },
    );

    it(
        'compares canonical builtin bindings without resolving raw names or contexts',
        function () {
            $registry = new FunctionRegistry();
            $binding  = $registry->resolveBuiltinFunctionBinding('round', 'math');
            $left     = new SassFunctionRef(
                'source-one',
                'one',
                builtinBinding: $binding,
            );
            $right    = new SassFunctionRef(
                'source-two',
                'two',
                builtinBinding: $binding,
            );

            $different = new SassFunctionRef(
                'source-one',
                'one',
                builtinBinding: $registry->resolveBuiltinFunctionBinding('ceil', 'math'),
            );

            $global = new SassFunctionRef(
                'round',
                builtinBinding: $registry->resolveBuiltinFunctionBinding('round'),
            );

            $unbound = new SassFunctionRef('source-one', 'one');

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBeTrue()
                    ->and(ValueEquality::equals($right, $left, $profile))->toBeTrue()
                    ->and(ValueEquality::equals($left, $different, $profile))->toBeFalse()
                    ->and(ValueEquality::equals($left, $global, $profile))->toBeFalse()
                    ->and(ValueEquality::equals($left, $unbound, $profile))->toBeFalse()
                    ->and(ValueEquality::equals($unbound, $left, $profile))->toBeFalse();
            }

            expect((new ValueSerializer())->serialize($global))->toBe('get-function("round")');
        },
    );

    it(
        'uses binding identity for comparison map-key and list-index profiles',
        function (Closure $create) {
            [$left, $right, $equal] = $create();

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($equal)
                    ->and(ValueEquality::equals($right, $left, $profile))->toBe($equal);
            }
        },
    )->with([
        'function names' => [fn() => [
            new SassFunctionRef('f'),
            new SassFunctionRef('f'),
            true,
        ]],
        'different functions' => [fn() => [
            new SassFunctionRef('f'),
            new SassFunctionRef('g'),
            false,
        ]],
        'function namespaces' => [fn() => [
            new SassFunctionRef('f', 'one'),
            new SassFunctionRef('f', 'two'),
            false,
        ]],
        'captured scope legacy profile' => [fn() => [
            new SassFunctionRef('f', capturedScope: new Scope()),
            new SassFunctionRef('f', capturedScope: new Scope()),
            true,
        ]],
        'css and sass references' => [fn() => [
            new SassFunctionRef('f', css: true),
            new SassFunctionRef('f'),
            false,
        ]],
        'same css references' => [fn() => [
            new SassFunctionRef('f', css: true),
            new SassFunctionRef('f', css: true),
            true,
        ]],
        'different css references' => [fn() => [
            new SassFunctionRef('f', css: true),
            new SassFunctionRef('g', css: true),
            false,
        ]],
        'shared function definition' => [function () {
            $definition = new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            );

            return [
                new SassFunctionRef('original', lockedDefinition: $definition),
                new SassFunctionRef(
                    'alias',
                    'module',
                    new Scope(),
                    $definition,
                ),
                true,
            ];
        }],
        'different function definitions' => [fn() => [
            new SassFunctionRef('f', lockedDefinition: new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            )),
            new SassFunctionRef('f', lockedDefinition: new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            )),
            false,
        ]],
        'locked and unlocked functions' => [fn() => [
            new SassFunctionRef('f', lockedDefinition: new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            )),
            new SassFunctionRef('f'),
            false,
        ]],
        'mixin names' => [fn() => [new SassMixin('button'), new SassMixin('button'), true]],
        'different mixins' => [fn() => [
            new SassMixin('one.button'),
            new SassMixin('two.button'),
            false,
        ]],
        'shared mixin definition' => [function () {
            $definition = new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            );

            return [
                new SassMixin('original', $definition),
                new SassMixin('alias', $definition),
                true,
            ];
        }],
        'different mixin definitions' => [fn() => [
            new SassMixin('button', new CallableDefinition([], [], new Scope(), 1)),
            new SassMixin('button', new CallableDefinition([], [], new Scope(), 1)),
            false,
        ]],
        'locked and unlocked mixins' => [fn() => [
            new SassMixin('button', new CallableDefinition([], [], new Scope(), 1)),
            new SassMixin('button'),
            false,
        ]],
        'shared module scope' => [function () {
            $scope = new Scope();

            return [new SassModule($scope), new SassModule($scope), true];
        }],
        'different module scopes' => [fn() => [
            new SassModule(new Scope()),
            new SassModule(new Scope()),
            false,
        ]],
        'unbound modules' => [fn() => [new SassModule(), new SassModule(), false]],
        'builtin modules' => [fn() => [
            new SassModule(new Scope(), 'math'),
            new SassModule(new Scope(), 'math'),
            true,
        ]],
        'different builtin modules' => [fn() => [
            new SassModule(builtinName: 'math'),
            new SassModule(builtinName: 'meta'),
            false,
        ]],
        'user and builtin modules' => [fn() => [
            new SassModule(new Scope()),
            new SassModule(builtinName: 'math'),
            false,
        ]],
        'function and mixin' => [fn() => [new SassFunctionRef('f'), new SassMixin('f'), false]],
        'module and string' => [fn() => [
            new SassModule(builtinName: 'math'),
            new SassString('get-module("math")'),
            false,
        ]],
    ]);

    it('uses binding comparison recursively without equating display text', function () {
        $scope      = new Scope();
        $definition = new CallableDefinition(
            [],
            [],
            $scope,
            1,
        );
        $left       = new SassFunctionRef('original', lockedDefinition: $definition);
        $right      = new SassFunctionRef('alias', lockedDefinition: $definition);
        $list       = new SassList([$left]);
        $map        = new SassMap([['key' => new SassString('callback'), 'value' => $left]]);

        expect(ValueEquality::equals(
            $list,
            new SassList([$right]),
            EqualityProfile::Comparison,
        ), )->toBeTrue()
            ->and(ValueEquality::equals(
                $map,
                new SassMap([['key' => new SassString('callback'), 'value' => $right]]),
                EqualityProfile::Comparison,
            ), )->toBeTrue()
            ->and($list->indexOf($right))->toBe(1)
            ->and(
                (new SassMap([['key' => $left, 'value' => new SassString('value')]]))->hasKey(
                    $right,
                ),
            )->toBeTrue()
            ->and(ValueEquality::equals(
                $left,
                new SassString('get-function("original")'),
                EqualityProfile::Comparison,
            ), )->toBeFalse();
    });

    it(
        'uses shared binding identity in immutable map updates merge and removal',
        function (Closure $create) {
            [$original, $alias, $different] = $create();

            $initial     = new SassString('initial');
            $replacement = new SassString('replacement');
            $map         = new SassMap([['key' => $original, 'value' => $initial]]);
            $updated     = $map->withValue($alias, $replacement);
            $merged      = $map->merge(
                new SassMap([['key' => $alias, 'value' => $replacement]]),
            );

            expect($map->get($alias))->toBe($initial)
                ->and($map->hasKey($different))->toBeFalse()
                ->and($updated->pairs)->toBe([['key' => $original, 'value' => $replacement]])
                ->and($merged->pairs)->toBe($updated->pairs)
                ->and($map->withoutKey($alias)->pairs)->toBe([])
                ->and($map->pairs)->toBe([['key' => $original, 'value' => $initial]])
                ->and((new SassList([$original, $different]))->indexOf($alias))->toBe(1)
                ->and((new SassList([$original, $different]))->indexOf($different))->toBe(2);
        },
    )->with([
        'function' => [function () {
            $definition = new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            );

            return [
                new SassFunctionRef('original', lockedDefinition: $definition),
                new SassFunctionRef('alias', lockedDefinition: $definition),
                new SassFunctionRef('different'),
            ];
        }],
        'mixin' => [function () {
            $definition = new CallableDefinition(
                [],
                [],
                new Scope(),
                1,
            );

            return [
                new SassMixin('one.button', $definition),
                new SassMixin('two.button', $definition),
                new SassMixin('different'),
            ];
        }],
        'module' => [function () {
            $scope = new Scope();

            return [
                new SassModule($scope),
                new SassModule($scope),
                new SassModule(new Scope()),
            ];
        }],
    ]);
});
