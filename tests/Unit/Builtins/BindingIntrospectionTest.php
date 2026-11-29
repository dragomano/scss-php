<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;

describe('Binding introspection data boundaries', function () {
    it(
        'returns direct and exported function references without evaluating raw defaults or bodies',
        function () {
            $moduleScope = new Scope();
            $default     = new VariableReferenceNode('seed');
            $parameter   = new ArgumentNode('value', $default);
            $body        = new ReturnNode(new VariableReferenceNode('value'));
            $definition  = new CallableDefinition(
                [$parameter],
                [$body],
                $moduleScope,
                42,
            );
            $moduleScope->setFunction('read_value', $definition);

            $env = new Environment();
            $env->getCurrentScope()->addModule('one', $moduleScope);
            $env->getCurrentScope()->addModule('two', $moduleScope);

            $meta    = new SassMetaModule();
            $context = new BuiltinCallContext($env, new FunctionRegistry());
            $direct  = $meta->call(
                'get-function',
                [new SassString('read_value')],
                [
                    'module' => new SassString('one'),
                ],
                $context,
            );
            $exports = $meta->call(
                'module-functions',
                [new SassString('two')],
                [],
                $context,
            );

            expect($direct)->toBeInstanceOf(SassFunctionRef::class)
                ->and($exports)->toBeInstanceOf(SassMap::class);

            /** @var SassFunctionRef $direct */
            /** @var SassMap $exports */
            $exported = $exports->get(new SassString('read-value'));

            expect($exported)->toBeInstanceOf(SassFunctionRef::class);

            /** @var SassFunctionRef $exported */
            $moduleScope->setFunction(
                'read-value',
                new CallableDefinition(
                    [],
                    [],
                    $moduleScope,
                    90,
                ),
            );
            $seed = new SassNumber(9);
            $moduleScope->setVariableLocal('seed', $seed);

            expect($direct->lockedDefinition)->toBe($definition)
                ->and($exported->lockedDefinition)->toBe($definition)
                ->and($direct->capturedScope)->toBe($moduleScope)
                ->and($exported->capturedScope)->toBe($moduleScope)
                ->and($definition->arguments)->toBe([$parameter])
                ->and($parameter->defaultValue)->toBe($default)
                ->and($definition->body)->toBe([$body])
                ->and($definition->line)->toBe(42)
                ->and($definition->closureScope->getVariable('seed'))->toBe($seed)
                ->and(ValueEquality::equals(
                    $direct,
                    $exported,
                    EqualityProfile::Comparison,
                ), )->toBeTrue();
        },
    );

    it(
        'keeps exported mixins locked when the module definition and namespace change',
        function () {
            $moduleScope = new Scope();
            $content     = new ContentNode();
            $definition  = new CallableDefinition(
                [],
                [$content],
                $moduleScope,
                7,
            );
            $moduleScope->setMixin('wrap', $definition);

            $env = new Environment();
            $env->getCurrentScope()->addModule('one', $moduleScope);
            $env->getCurrentScope()->addModule('two', $moduleScope);

            $meta    = new SassMetaModule();
            $context = new BuiltinCallContext($env, new FunctionRegistry());
            $direct  = $meta->call(
                'get-mixin',
                [new SassString('wrap')],
                [
                    'module' => new SassString('one'),
                ],
                $context,
            );
            $exports = $meta->call(
                'module-mixins',
                [new SassString('two')],
                [],
                $context,
            );

            expect($direct)->toBeInstanceOf(SassMixin::class)
                ->and($exports)->toBeInstanceOf(SassMap::class);

            /** @var SassMixin $direct */
            /** @var SassMap $exports */
            $exported = $exports->get(new SassString('wrap'));

            expect($exported)->toBeInstanceOf(SassMixin::class);

            /** @var SassMixin $exported */
            $moduleScope->setMixin('wrap', new CallableDefinition([], [], $moduleScope, 20));
            $env->getCurrentScope()->addModule('one', new Scope());

            expect($direct->name)->toBe('one.wrap')
                ->and($exported->name)->toBe('two.wrap')
                ->and($direct->lockedDefinition)->toBe($definition)
                ->and($exported->lockedDefinition)->toBe($definition)
                ->and($definition->body)->toBe([$content])
                ->and($definition->closureScope)->toBe($moduleScope)
                ->and(ValueEquality::equals(
                    $direct,
                    $exported,
                    EqualityProfile::MapKey,
                ), )->toBeTrue();
        },
    );

    it(
        'separates export snapshots from the live module handle and preserves stored null',
        function () {
            $moduleScope = new Scope();
            $moduleScope->setVariableLocal('size', new SassNumber(1));
            $moduleScope->setVariableLocal('nothing', SassNull::instance());
            $env = new Environment();
            $env->getCurrentScope()->addModule('tools', $moduleScope);

            $meta    = new SassMetaModule();
            $context = new BuiltinCallContext($env, new FunctionRegistry());
            $handle  = $meta->call(
                'get-module',
                [new SassString('tools')],
                [],
                $context,
            );
            $before  = $meta->call(
                'module-variables',
                [new SassString('tools')],
                [],
                $context,
            );
            $latest  = new SassNumber(9);
            $moduleScope->setVariableLocal('size', $latest);
            $after = $meta->call(
                'module-variables',
                [new SassString('tools')],
                [],
                $context,
            );
            $env->getCurrentScope()->addModule('tools', new Scope());

            expect($handle)->toBeInstanceOf(SassModule::class)
                ->and($before)->toBeInstanceOf(SassMap::class)
                ->and($after)->toBeInstanceOf(SassMap::class);

            /** @var SassModule $handle */
            /** @var SassMap $before */
            /** @var SassMap $after */
            expect($handle->scope)->toBe($moduleScope)
                ->and($handle->scope->getVariable('size'))->toBe($latest)
                ->and($before->get(new SassString('size')))->toEqual(new SassNumber(1))
                ->and($after->get(new SassString('size')))->toEqual(new SassNumber(9))
                ->and($before->hasKey(new SassString('nothing')))->toBeTrue()
                ->and($before->get(new SassString('nothing')))->toBe(SassNull::instance())
                ->and($before->hasKey(new SassString('missing')))->toBeFalse();
        },
    );

    it(
        'retains builtin export identity when the active namespace bindings change',
        function () {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:math', 'one');
            $registry->registerUse('sass:math', 'two');
            $context = new BuiltinCallContext(new Environment(), $registry);
            $meta    = new SassMetaModule();
            $direct  = $meta->call(
                'get-function',
                [new SassString('is_unitless')],
                [
                    'module' => new SassString('one'),
                ],
                $context,
            );
            $exports = $meta->call(
                'module-functions',
                [new SassString('two')],
                [],
                $context,
            );

            expect($direct)->toBeInstanceOf(SassFunctionRef::class)
                ->and($exports)->toBeInstanceOf(SassMap::class);

            /** @var SassFunctionRef $direct */
            /** @var SassMap $exports */
            $exported = $exports->get(new SassString('is-unitless'));

            expect($exported)->toBeInstanceOf(SassFunctionRef::class);

            /** @var SassFunctionRef $exported */
            $binding = $direct->builtinBinding;
            $registry->bindModules(new BuiltinModuleBindings());
            $registry->registerUse('sass:math', 'three');

            expect($binding)->not->toBeNull()
                ->and($exported->builtinBinding)->toBe($binding)
                ->and($registry->resolveBuiltinFunctionBinding('is-unitless', 'three'))->toBe(
                    $binding,
                )
                ->and($direct->name)->toBe('is_unitless')
                ->and($direct->module)->toBe('one')
                ->and($direct->lockedDefinition)->toBeNull()
                ->and(ValueEquality::equals(
                    $direct,
                    $exported,
                    EqualityProfile::ListIndex,
                ), )->toBeTrue();
        },
    );

    it(
        'reads the nearest content binding through meta without changing caller state',
        function () {
            $caller = new Scope();
            $caller->setVariableLocal('captured', new SassNumber(1));
            $outer = new ContentBlock(
                true,
                [],
                [new ArgumentNode('value')],
                $caller,
            );
            $scope = new Scope();
            $scope->setContentBlock($outer);
            $env     = new Environment($scope);
            $context = new BuiltinCallContext($env);
            $meta    = new SassMetaModule();

            expect($meta->call('content-exists', [], [], $context)->value)->toBeTrue();

            $env->enterScope();
            $inner = new ContentBlock(
                false,
                [],
                [],
                new Scope(),
            );
            $env->getCurrentScope()->setContentBlock($inner);

            expect($meta->call('content-exists', [], [], $context)->value)->toBeFalse();

            $env->exitScope();
            $updated = new SassNumber(9);
            $caller->setVariableLocal('captured', $updated);

            expect($meta->call('content-exists', [], [], $context)->value)->toBeTrue()
                ->and($scope->contentBlock())->toBe($outer)
                ->and($outer->body)->toBe([])
                ->and($outer->closureScope->getVariable('captured'))->toBe($updated)
                ->and($scope->getVariables())->toBe([]);
        },
    );
});
