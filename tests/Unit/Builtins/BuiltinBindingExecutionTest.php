<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvokerInterface;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Builtin binding execution', function () {
    it(
        'calls a saved binding with canonical arguments and the original call context',
        function (bool $global) {
            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn('custom');
            $module->shouldReceive('getFunctions')->andReturn(['read-value']);
            $module->shouldReceive('getGlobalAliases')->andReturn(
                ['read-test' => 'read-value'],
            );

            $registry = new FunctionRegistry([$module]);
            $registry->registerUse('sass:custom', 'before');

            $binding = $registry->resolveBuiltinFunctionBinding(
                $global ? 'read_test' : 'read_value',
                $global ? null : 'before',
            );

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */

            $registry->bindModules(new BuiltinModuleBindings());
            $registry->registerUse('sass:math', 'before');

            $env        = new Environment();
            $positional = new SassNumber(1);
            $named      = new SassString('two');
            $raw        = [new StringNode('source')];
            $warnings   = [];

            $warning = static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            };

            $context = new BuiltinCallContext(
                $env,
                $registry,
                $warning,
                'outer',
                $raw,
                25,
            );
            $result  = new SassString('result');

            $module->shouldReceive('call')->once()->withArgs(static function (
                string $name,
                array $arguments,
                array $keywords,
                BuiltinCallContext $actual,
            ) use ($env, $registry, $positional, $named, $warning, $raw, $global): bool {
                expect($name)->toBe('read-value')
                    ->and($arguments)->toBe([$positional])
                    ->and($keywords)->toBe(['value' => $named])
                    ->and($actual->environment)->toBe($env)
                    ->and($actual->registry)->toBe($registry)
                    ->and($actual->logWarning)->toBe($warning)
                    ->and($actual->rawArguments)->toBe($raw)
                    ->and($actual->callLine)->toBe(25)
                    ->and($actual->builtinDisplayName)->toBe(
                        $global ? 'read-test' : 'custom.read-value',
                    );

                $actual->warn('bound warning');

                return true;
            })->andReturn($result);

            expect($registry->tryCallBinding(
                $binding,
                new ResolvedCallArguments([
                    $positional,
                ], ['value' => $named]),
                $context,
            ), )
                ->toBe($result)
                ->and($warnings)->toBe(['bound warning'])
                ->and($context->builtinDisplayName)->toBe('outer');
        },
    )->with([false, true]);

    it(
        'keeps the selected implementation alive until the last retired binding is released',
        function () {
            $create = static fn(string $tag): ModuleInterface => new class (
                $tag,
            ) implements ModuleInterface {
                public function __construct(private readonly string $tag) {}

                public function getName(): string
                {
                    return 'custom';
                }

                public function getFunctions(): array
                {
                    return ['read'];
                }

                public function getVariables(): array
                {
                    return [];
                }

                public function getGlobalAliases(): array
                {
                    return ['read-test' => 'read'];
                }

                public function call(
                    string $name,
                    array $positional,
                    array $named,
                    ?BuiltinCallContext $context,
                ): SassValue {
                    return new SassString($this->tag);
                }
            };

            $original	  = $create('original');
            $weakModule	= WeakReference::create($original);
            $registry	  = new FunctionRegistry([$original]);
            $moduleBinding = $registry->resolveBuiltinFunctionBinding('read', 'custom');
            $globalBinding = $registry->resolveBuiltinFunctionBinding('read-test');

            expect($moduleBinding)->toBeInstanceOf(BuiltinFunctionBinding::class)
                ->and($globalBinding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $moduleBinding */
            /** @var BuiltinFunctionBinding $globalBinding */
            $weakBinding = WeakReference::create($moduleBinding);

            $registry->registerModule($original);

            expect($registry->resolveBuiltinFunctionBinding('read', 'custom'))->toBe(
                $moduleBinding,
            );

            $registry->registerModule($create('replacement'));

            unset($original);

            $replacement = $registry->resolveBuiltinFunctionBinding('read', 'custom');

            expect($replacement)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $replacement */
            expect(
                $registry->tryCallBinding($moduleBinding, new ResolvedCallArguments([], [])),
            )->toEqual(
                new SassString('original'),
            )
                ->and($registry->tryCallBinding(
                    $globalBinding,
                    new ResolvedCallArguments([], []),
                ), )->toEqual(new SassString('original'))
                ->and(
                    $registry->tryCallBinding($replacement, new ResolvedCallArguments([], [])),
                )->toEqual(
                    new SassString('replacement'),
                )
                ->and(
                    $registry->tryCall('read-test', new ResolvedCallArguments([], [])),
                )->toEqual(
                    new SassString('replacement'),
                )
                ->and($replacement)->not->toBe($moduleBinding)
                ->and($weakModule->get())->not->toBeNull();

            unset($moduleBinding);
            expect($weakBinding->get())->toBeNull()
                ->and($weakModule->get())->not->toBeNull();

            unset($globalBinding);
            expect($weakModule->get())->toBeNull();
        },
    );

    it('retires withdrawn global aliases when a module is replaced', function () {
        $original = mock(ModuleInterface::class);
        $original->shouldReceive('getName')->andReturn('custom');
        $original->shouldReceive('getGlobalAliases')->andReturn([
            'withdrawn-test' => 'read',
            'kept-test' => 'read',
            'shared-test' => 'read',
        ]);
        $original->shouldReceive('call')->once()->with(
            'read',
            [],
            [],
            Mockery::type(BuiltinCallContext::class),
        )
            ->andReturn(new SassString('original'));

        $other = mock(ModuleInterface::class);
        $other->shouldReceive('getName')->andReturn('other');
        $other->shouldReceive('getGlobalAliases')->andReturn(['shared-test' => 'read']);

        $replacement = mock(ModuleInterface::class);
        $replacement->shouldReceive('getName')->andReturn('custom');
        $replacement->shouldReceive('getGlobalAliases')->andReturn(['kept-test' => 'read']);
        $replacement->shouldReceive('call')->once()->with(
            'read',
            [],
            [],
            Mockery::type(BuiltinCallContext::class),
        )
            ->andReturn(new SassString('replacement'));

        $registry = new FunctionRegistry([$original, $other]);
        $saved = $registry->resolveBuiltinFunctionBinding('withdrawn_test');
        $shared = $registry->resolveBuiltinFunctionBinding('shared-test');

        expect($saved)->toBeInstanceOf(BuiltinFunctionBinding::class)
            ->and($shared)->toBeInstanceOf(BuiltinFunctionBinding::class)
            ->and($shared?->module)->toBe('other');
        /** @var BuiltinFunctionBinding $saved */
        $registry->registerModule($replacement);
        $arguments = new ResolvedCallArguments([], []);

        expect($registry->hasFunction('withdrawn-test'))->toBeFalse()
            ->and($registry->resolveBuiltinFunctionBinding('withdrawn_test'))->toBeNull()
            ->and($registry->tryCall('withdrawn-test', $arguments))->toBeNull()
            ->and($registry->tryCall('kept-test', $arguments))->toEqual(
                new SassString('replacement'),
            )
            ->and($registry->resolveBuiltinFunctionBinding('shared-test'))->toBe($shared)
            ->and($registry->tryCallBinding($saved, $arguments))->toEqual(
                new SassString('original'),
            );
    });

    it(
        'rejects fabricated bindings and bindings owned by another registry',
        function (bool $foreign) {
            $registry = new FunctionRegistry();

            $binding = $foreign
                ? (new FunctionRegistry())->resolveBuiltinFunctionBinding('round', 'math')
                : new BuiltinFunctionBinding('math', 'round');

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */

            expect(fn() => $registry->tryCallBinding($binding, new ResolvedCallArguments([
                new SassNumber(1.5),
            ], [])), )
                ->toThrow(
                    LogicException::class,
                    'Builtin function binding was not created by this registry.',
                );
        },
    )->with([false, true]);

    it(
        'uses the same CSS deferral policy for a bound and a named builtin',
        function (string $moduleName, bool $global, bool $canDefer) {
            $module = mock(ModuleInterface::class);
            $module->shouldReceive('getName')->andReturn($moduleName);
            $module->shouldReceive('getFunctions')->andReturn(['read']);
            $module->shouldReceive('getGlobalAliases')->andReturn(['read-test' => 'read']);

            $error = new DeferToCssFunctionException('deferred');

            $module->shouldReceive('call')->twice()->andThrow($error);

            $registry = new FunctionRegistry([$module]);
            $registry->registerUse('sass:' . $moduleName, 'tools');

            $binding = $registry->resolveBuiltinFunctionBinding(
                $global ? 'read-test' : 'read',
                $global ? null : 'tools',
            );

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */

            $bound = static fn(): ?SassValue => $registry->tryCallBinding(
                $binding,
                new ResolvedCallArguments([], []),
            );
            $named = static fn(): ?SassValue => $registry->tryCall(
                $global ? 'read-test' : 'tools.read',
                new ResolvedCallArguments([], []),
            );

            if ($canDefer) {
                expect($bound())->toBeNull()->and($named())->toBeNull();
            } else {
                expect($bound)->toThrow($error)->and($named)->toThrow($error);
            }
        },
    )->with([['custom', false, false], ['custom', true, true], ['color', false, true]]);

    it('keeps global deprecation separate from the selected star-import binding', function () {
        $registry = new FunctionRegistry();
        $global   = $registry->resolveBuiltinFunctionBinding('round');

        $registry->registerUse('sass:math', '*');

        $star = $registry->resolveBuiltinFunctionBinding('round');

        expect($global)->toBeInstanceOf(BuiltinFunctionBinding::class)
            ->and($star)->toBeInstanceOf(BuiltinFunctionBinding::class);
        /** @var BuiltinFunctionBinding $global */
        /** @var BuiltinFunctionBinding $star */
        $warnings = [];

        $context = new BuiltinCallContext(registry: $registry, logWarning: static function (
            string $message,
        ) use (
            &$warnings
        ): void {
            $warnings[] = $message;
        });

        expect($registry->tryCallBinding(
            $star,
            new ResolvedCallArguments([
                new SassNumber(1.5),
            ], []),
            $context,
        ), )->toEqual(new SassNumber(2.0))
            ->and($warnings)->toBe([])
            ->and($registry->tryCallBinding(
                $global,
                new ResolvedCallArguments([
                    new SassNumber(1.5),
                ], []),
                $context,
            ), )->toEqual(new SassNumber(2.0))
            ->and($warnings)->toHaveCount(1)
            ->and($warnings[0])->toBe('round() is deprecated. Suggestion: math.round(1.5)');
    });

    it('invokes a saved meta reference after the active alias is rebound', function () {
        $registry = new FunctionRegistry();
        $registry->registerUse('sass:string', 'tools');

        $meta      = new SassMetaModule();
        $context   = new BuiltinCallContext(new Environment(), $registry);
        $reference = $meta->call(
            'get-function',
            [new SassString('length')],
            ['module' => new SassString('tools')],
            $context,
        );

        expect($reference)->toBeInstanceOf(SassFunctionRef::class);

        $registry->bindModules(new BuiltinModuleBindings());
        $registry->registerUse('sass:list', 'tools');

        /** @var SassFunctionRef $reference */
        $invoker = mock(FunctionInvokerInterface::class);
        $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(static function (
            SassFunctionRef $actual,
            ResolvedCallArguments $arguments,
            Environment $environment,
        ) use ($reference, $context): bool {
            return $actual === $reference && $arguments->named === [] && $environment === $context->environment;
        })->andReturnUsing(static function (
            SassFunctionRef $actual,
            ResolvedCallArguments $arguments,
        ) use ($registry, $context): ?SassValue {
            expect($actual->builtinBinding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */
            $binding = $actual->builtinBinding;

            return $registry->tryCallBinding(
                $binding,
                $arguments,
                $context,
            );
        });

        $context = new BuiltinCallContext(
            $context->environment,
            $registry,
            functionInvoker: $invoker,
        );

        expect($meta->call(
            'call',
            [$reference, new SassString('abcd')],
            [],
            $context,
        ), )->toEqual(new SassNumber(4));
    });
});
