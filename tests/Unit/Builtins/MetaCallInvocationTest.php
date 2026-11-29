<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Meta reference invocation', function () {
    beforeEach(function () {
        $this->compilerContext = new CompilerContext();
        $this->registry        = $this->compilerContext->functionRegistry;
        $this->environment     = new Environment();
        $this->module          = new SassMetaModule();

        $capture = mock(ModuleInterface::class);
        $capture->shouldReceive('getName')->andReturn('probe');
        $capture->shouldReceive('getFunctions')->andReturn(['capture']);
        $capture->shouldReceive('getGlobalAliases')->andReturn(
            ['capture-invoker' => 'capture'],
        );
        $capture->shouldReceive('call')->once()->andReturnUsing(function (
            string $name,
            array $positional,
            array $named,
            BuiltinCallContext $context,
        ): SassString {
            $this->invocationContext = $context;

            return new SassString('captured');
        });

        $this->registry->registerModule($capture);

        $this->createRuntime = function (Style $style = Style::EXPANDED): void {
            $runtime = RuntimeFactory::createRuntime(
                options: new CompilerOptions(style: $style),
                context: $this->compilerContext,
            );

            $runtime->evaluation()->evaluate(
                new FunctionNode('capture-invoker', line: 23),
                $this->environment,
            );
        };
    });

    it(
        'attempts a deferred builtin once and preserves ready input',
        function (bool $global, bool $namedHead, Style $style) {
            ($this->createRuntime)($style);

            $builtin = mock(ModuleInterface::class);
            $builtin->shouldReceive('getName')->andReturn('color');
            $builtin->shouldReceive('getFunctions')->andReturn(['read']);
            $builtin->shouldReceive('getGlobalAliases')->andReturn(['read-test' => 'read']);

            $this->registry->registerModule($builtin);

            $binding = $this->registry->resolveBuiltinFunctionBinding(
                $global ? 'read-test' : 'read',
                $global ? null : 'color',
            );

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */
            $reference = new SassFunctionRef(
                'read',
                'retired',
                builtinBinding: $binding,
            );
            $value     = new SassString('#{$must_not_evaluate}', true);

            $builtin->shouldReceive('call')->once()->withArgs(function (
                string $name,
                array $positional,
                array $named,
                BuiltinCallContext $context,
            ) use ($value, $global, $namedHead): bool {
                $this->lastBuiltinContext = $context;

                expect($name)->toBe('read')
                    ->and($positional)->toBe($namedHead ? [] : [$value])
                    ->and($named)->toBe([])
                    ->and($context->callLine)->toBe(23)
                    ->and($context->environment)->toBe($this->environment)
                    ->and($context->registry)->toBe($this->registry)
                    ->and($context->builtinDisplayName)->toBe(
                        $global ? 'read-test' : 'color.read',
                    );

                return true;
            })->andThrow(new DeferToCssFunctionException('deferred'));

            $invoke = fn() => $this->module->call(
                'call',
                $namedHead ? [] : [$reference, $value],
                $namedHead ? ['function' => $reference] : [],
                $this->invocationContext,
            );

            if ($namedHead) {
                expect($invoke)->toThrow(
                    InvalidCssValueException::class,
                    "() isn't a valid CSS value.",
                );
            } else {
                $result = $invoke();
                expect($result)->toBeInstanceOf(SassString::class);
                /** @var SassString $result */
                expect($result->value)->toBe(
                    ($global ? 'read-test' : 'read') . '("#{$must_not_evaluate}")',
                )
                    ->and($result->quoted)->toBeFalse();
            }

            expect($this->lastBuiltinContext->rawArguments)->toBeNull()
                ->and($this->compilerContext->callableDepth()->depth())->toBe(0)
                ->and($value->value)->toBe('#{$must_not_evaluate}')
                ->and($value->quoted)->toBeTrue();
        },
    )->with([false, true])->with([false, true])->with([Style::EXPANDED, Style::COMPRESSED]);

    it(
        'keeps a saved builtin implementation after module replacement',
        function (bool $global) {
            ($this->createRuntime)();

            $original = mock(ModuleInterface::class);
            $original->shouldReceive('getName')->andReturn('custom');
            $original->shouldReceive('getFunctions')->andReturn(['read']);
            $original->shouldReceive('getGlobalAliases')->andReturn(['read-test' => 'read']);

            $this->registry->registerModule($original);

            $binding = $this->registry->resolveBuiltinFunctionBinding(
                $global ? 'read-test' : 'read',
                $global ? null : 'custom',
            );

            expect($binding)->toBeInstanceOf(BuiltinFunctionBinding::class);
            /** @var BuiltinFunctionBinding $binding */
            $value = new SassString('original', true);

            $original->shouldReceive('call')->once()->andReturn($value);

            $replacement = mock(ModuleInterface::class);
            $replacement->shouldReceive('getName')->andReturn('custom');
            $replacement->shouldReceive('getFunctions')->andReturn(['read']);
            $replacement->shouldReceive('getGlobalAliases')->andReturn(['read-test' => 'read']);
            $replacement->shouldNotReceive('call');

            $this->registry->registerModule($replacement);

            expect($this->module->call(
                'call',
                [
                    new SassFunctionRef('read', builtinBinding: $binding),
                ],
                [],
                $this->invocationContext,
            ), )
                ->toBe($value);
        },
    )->with([false, true]);

    it('uses a captured user definition before a same-named global builtin', function () {
        ($this->createRuntime)();

        $scope = new Scope();
        $scope->defineFunction(
            'abs',
            [],
            [new ReturnNode(new NumberNode(42))],
        );

        $reference = new SassFunctionRef('abs', capturedScope: $scope);

        $result = $this->module->call(
            'call',
            [$reference],
            [],
            $this->invocationContext,
        );

        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(42)
            ->and($this->compilerContext->callableDepth()->depth())->toBe(0);
    });

    it(
        'rejects deferred CSS keywords after one builtin attempt',
        function (string|int $keyword) {
            ($this->createRuntime)();

            $builtin = mock(ModuleInterface::class);
            $builtin->shouldReceive('getName')->andReturn('color');
            $builtin->shouldReceive('getFunctions')->andReturn(['read']);
            $builtin->shouldReceive('getGlobalAliases')->andReturn([]);

            $this->registry->registerModule($builtin);

            $binding = $this->registry->resolveBuiltinFunctionBinding('read', 'color');
            $value   = new SassString('#{$must_not_evaluate}', true);

            $builtin->shouldReceive('call')->once()->withArgs(static function (
                string $name,
                array $positional,
                array $named,
            ) use ($keyword, $value): bool {
                return $name === 'read' && $positional === [] && $named === [$keyword => $value];
            })->andThrow(new DeferToCssFunctionException('deferred'));

            expect(fn() => $this->module->call(
                'call',
                [new SassFunctionRef(
                    'read',
                    'color',
                    builtinBinding: $binding,
                )],
                [$keyword => $value],
                $this->invocationContext,
            ))->toThrow(
                InvalidCssValueException::class,
                "Plain CSS functions don't support keyword arguments.",
            );
        },
    )->with(['raw_name', 1]);

    it('rethrows a non-CSS builtin failure once and restores the enclosing call', function () {
        ($this->createRuntime)();

        $builtin = mock(ModuleInterface::class);
        $builtin->shouldReceive('getName')->andReturn('custom');
        $builtin->shouldReceive('getFunctions')->andReturn(['read']);
        $builtin->shouldReceive('getGlobalAliases')->andReturn([]);

        $this->registry->registerModule($builtin);

        $binding = $this->registry->resolveBuiltinFunctionBinding('read', 'custom');
        $error   = new DeferToCssFunctionException('not CSS');

        $builtin->shouldReceive('call')->once()->andThrow($error);

        expect(fn() => $this->module->call(
            'call',
            [new SassFunctionRef(
                'read',
                'custom',
                builtinBinding: $binding,
            )],
            [],
            $this->invocationContext,
        ))->toThrow($error);

        $scope = new Scope();
        $scope->defineFunction(
            'read',
            [],
            [new ReturnNode(new NumberNode(42))],
        );

        $result = $this->module->call(
            'call',
            [new SassFunctionRef('read', capturedScope: $scope)],
            [],
            $this->invocationContext,
        );

        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(42)
            ->and($this->compilerContext->callableDepth()->depth())->toBe(0);
    });

    it(
        'preserves the enclosing warning callback for builtin names and references',
        function (bool $global, bool $stringHead) {
            ($this->createRuntime)();

            $builtin = mock(ModuleInterface::class);
            $builtin->shouldReceive('getName')->andReturn('custom');
            $builtin->shouldReceive('getFunctions')->andReturn(['read']);
            $builtin->shouldReceive('getGlobalAliases')->andReturn(['read-test' => 'read']);

            $this->registry->registerModule($builtin);
            $this->registry->registerUse('sass:custom', 'tools');

            $binding = $this->registry->resolveBuiltinFunctionBinding(
                $global ? 'read-test' : 'read',
                $global ? null : 'custom',
            );
            $value   = new SassString('result', true);

            $builtin->shouldReceive('call')->once()->andReturnUsing(static function (
                string $name,
                array $positional,
                array $named,
                BuiltinCallContext $context,
            ) use ($value): SassString {
                $context->warn('builtin warning');

                return $value;
            });

            $warnings = [];
            $warning  = static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            };

            $context = new BuiltinCallContext(
                $this->environment,
                $this->registry,
                $warning,
                callLine: 23,
                functionInvoker: $this->invocationContext->functionInvoker,
            );

            $head = $stringHead
                ? new SassString('read-test')
                : new SassFunctionRef('read', builtinBinding: $binding);

            expect($this->module->call('call', [$head], [], $context))
                ->toBe($value)
                ->and($warnings)->toBe(['builtin warning']);
        },
    )->with([
        'global string'    => [true, true],
        'global reference' => [true, false],
        'module reference' => [false, false],
    ]);

    it(
        'keeps a qualified string head in CSS without invoking the builtin or its warning callback',
        function () {
            ($this->createRuntime)();

            $builtin = mock(ModuleInterface::class);
            $builtin->shouldReceive('getName')->andReturn('custom');
            $builtin->shouldReceive('getFunctions')->andReturn(['read']);
            $builtin->shouldReceive('getGlobalAliases')->andReturn([]);
            $builtin->shouldNotReceive('call');

            $this->registry->registerModule($builtin);
            $this->registry->registerUse('sass:custom', 'tools');

            $warnings = [];

            $context = new BuiltinCallContext(
                $this->environment,
                $this->registry,
                static function (string $message) use (&$warnings): void {
                    $warnings[] = $message;
                },
                functionInvoker: $this->invocationContext->functionInvoker,
            );

            $value  = new SassString('#{$must_not_evaluate}', true);
            $result = $this->module->call(
                'call',
                [new SassString('tools.read'), $value],
                [],
                $context,
            );

            expect($result)->toBeInstanceOf(SassString::class);
            /** @var SassString $result */
            expect($result->value)->toBe('tools.read("#{$must_not_evaluate}")')
                ->and($warnings)->toBe([])
                ->and($value->value)->toBe('#{$must_not_evaluate}');
        },
    );

    it(
        'invokes a string user name with the original ready argument',
        function (bool $quoted, Style $style) {
            ($this->createRuntime)($style);

            $this->environment->getCurrentScope()->defineFunction(
                'echo',
                [new ArgumentNode('value')],
                [new ReturnNode(new VariableReferenceNode('value'))],
            );

            $value = new SassString('#{$must_not_evaluate}', true);

            expect($this->module->call(
                'call',
                [
                    new SassString('echo', $quoted),
                    $value,
                ],
                [],
                $this->invocationContext,
            ), )
                ->toBe($value);
        },
    )->with([false, true])->with([Style::EXPANDED, Style::COMPRESSED]);

    it(
        'uses the current user definition before a global builtin for a string name',
        function (bool $quoted) {
            ($this->createRuntime)();
            $this->environment->getCurrentScope()->defineFunction(
                'abs',
                [],
                [new ReturnNode(new NumberNode(42))],
            );

            $result = $this->module->call(
                'call',
                [new SassString('abs', $quoted)],
                [],
                $this->invocationContext,
            );

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(42);
        },
    )->with([false, true]);

    it('builds ready CSS directly for a string name', function (bool $quoted, Style $style) {
        ($this->createRuntime)($style);
        $value = new SassString('#{$must_not_evaluate}', true);

        $result = $this->module->call(
            'call',
            [new SassString('custom', $quoted), $value],
            [],
            $this->invocationContext,
        );

        expect($result)->toBeInstanceOf(SassString::class);
        /** @var SassString $result */
        expect($result->value)->toBe('custom("#{$must_not_evaluate}")')
            ->and($result->quoted)->toBeFalse()
            ->and($value->value)->toBe('#{$must_not_evaluate}')
            ->and($value->quoted)->toBeTrue();
    })->with([false, true])->with([Style::EXPANDED, Style::COMPRESSED]);

    it('resolves a string user name again after its definition changes', function () {
        ($this->createRuntime)();

        $scope = $this->environment->getCurrentScope();
        $name  = new SassString('current', true);

        $scope->defineFunction(
            'current',
            [],
            [new ReturnNode(new NumberNode(1))],
        );

        $first = $this->module->call(
            'call',
            [$name],
            [],
            $this->invocationContext,
        );

        $scope->defineFunction(
            'current',
            [],
            [new ReturnNode(new NumberNode(2))],
        );

        $second = $this->module->call(
            'call',
            [$name],
            [],
            $this->invocationContext,
        );

        expect($first)->toBeInstanceOf(SassNumber::class)
            ->and($second)->toBeInstanceOf(SassNumber::class)
            ->and($first->value)->toBe(1)
            ->and($second->value)->toBe(2);
    });

    it(
        'rejects CSS string keywords without rebuilding named expression nodes',
        function (string|int $keyword) {
            ($this->createRuntime)();

            expect(fn() => $this->module->call(
                'call',
                [new SassString('custom', true)],
                [$keyword => new SassString('#{$must_not_evaluate}', true)],
                $this->invocationContext,
            ))->toThrow(
                InvalidCssValueException::class,
                "Plain CSS functions don't support keyword arguments.",
            );
        },
    )->with(['raw_name', 1]);
});
