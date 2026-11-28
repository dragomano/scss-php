<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvokerInterface;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Meta call head validation', function () {
    it(
        'passes CSS references and ready arguments through the invocation port',
        function (bool $namedHead, bool $withKeyword) {
            $module      = new SassMetaModule();
            $environment = new Environment();
            $reference   = new SassFunctionRef('theme.opaque', css: true);
            $value       = new SassString('#{$not_evaluated}', true);
            $keywords    = $withKeyword ? ['value' => SassBoolean::fromBool(false)] : [];
            $result      = new SassString('opaque result');
            $warning     = static function (string $message): void {};

            $invoker = mock(FunctionInvokerInterface::class);
            $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(
                static function (
                    SassFunctionRef $function,
                    ResolvedCallArguments $arguments,
                    Environment $env,
                    int $line,
                    ?Closure $logWarning,
                ) use (
                    $reference,
                    $value,
                    $keywords,
                    $environment,
                    $warning,
                    $namedHead
                ): bool {
                    expect($function)->toBe($reference)
                        ->and($arguments->positional)->toBe($namedHead ? [] : [$value])
                        ->and($arguments->named)->toBe($keywords)
                        ->and($env)->toBe($environment)
                        ->and($line)->toBe(17)
                        ->and($logWarning)->toBe($warning);

                    return true;
                },
            )->andReturn($result);

            $context = new BuiltinCallContext(
                $environment,
                new FunctionRegistry(),
                $warning,
                callLine: 17,
                functionInvoker: $invoker,
            );

            expect($module->call(
                'call',
                $namedHead ? [] : [
                    $reference,
                    $value,
                ],
                $namedHead ? ['function' => $reference] + $keywords : $keywords,
                $context,
            ), )
                ->toBe($result);
        },
    )->with([false, true])->with([false, true]);

    it('requires invocation services for CSS references', function (bool $withEnvironment) {
        $invoker = mock(FunctionInvokerInterface::class);
        $invoker->shouldNotReceive('invokeFunctionReference');

        $context = new BuiltinCallContext(
            $withEnvironment ? new Environment() : null,
            new FunctionRegistry(),
            functionInvoker: $withEnvironment ? null : $invoker,
        );

        expect(fn() => (new SassMetaModule())->call(
            'call',
            [
                new SassFunctionRef('custom', css: true),
            ],
            [],
            $context,
        ), )
            ->toThrow(
                LogicException::class,
                'meta.call requires a function invocation context.',
            );
    })->with([false, true]);

    it(
        'rejects a supplied invalid head before requiring execution services',
        function (Closure $create, string $type, bool $named) {
            $module = new SassMetaModule();
            $value  = $create();

            expect(fn() => $module->call(
                'call',
                $named ? [] : [
                    $value,
                ],
                $named ? ['function' => $value] : [],
            ), )
                ->toThrow(
                    InvalidArgumentTypeException::class,
                    'meta.call() $function expects a function reference or string, got ' . $type . '.',
                );
        },
    )->with([
        'null'         => [fn() => SassNull::instance(), 'null'],
        'false'        => [fn() => SassBoolean::fromBool(false), 'bool'],
        'number'       => [fn() => new SassNumber(12, 'px'), 'number'],
        'list'         => [fn() => new SassList(), 'list'],
        'map'          => [fn() => new SassMap([]), 'map'],
        'mixin'        => [fn() => new SassMixin('m'), 'mixin'],
        'module'       => [fn() => new SassModule(builtinName: 'meta'), 'module'],
        'raw function' => [fn() => new SassCssFunction('unknown'), 'function'],
        'calculation'  => [fn() => new SassCalculation('calc'), 'calculation'],
    ])->with([false, true]);

    it(
        'reports a missing head even when forwarded keywords are present',
        function (bool $numeric) {
            $module = new SassMetaModule();

            expect(fn() => $module->call(
                'call',
                [],
                [$numeric ? 1 : 'value' => SassNull::instance()],
            ), )
                ->toThrow(MissingArgumentException::class, 'Missing argument $function.');
        },
    )->with([false, true]);

    it(
        'keeps duplicate-head priority over invalid type and execution services',
        function (bool $same) {
            $module = new SassMetaModule();
            $value  = SassNull::instance();

            expect(fn() => $module->call(
                'call',
                [
                    $value,
                ],
                ['function' => $same ? $value : new SassNumber(1)],
            ), )
                ->toThrow(
                    DuplicateArgumentException::class,
                    'Argument $function was passed both by position and by name.',
                );
        },
    )->with([false, true]);

    it(
        'treats a missing registry as an assembly error for a valid head',
        function (bool $string, bool $withContext) {
            $module = new SassMetaModule();

            expect(fn() => $module->call(
                'call',
                [
                    $string ? new SassString('f') : new SassFunctionRef('f'),
                ],
                [],
                $withContext ? new BuiltinCallContext() : null,
            ), )
                ->toThrow(
                    LogicException::class,
                    'meta.call requires a function registry context.',
                );
        },
    )->with([false, true])->with([false, true]);

    it('invokes string names with ready arguments and source context', function (bool $quoted) {
        $module      = new SassMetaModule();
        $environment = new Environment();
        $registry    = new FunctionRegistry();
        $value       = new SassString('#{$not_evaluated}', true);
        $result      = new SassCssFunction('unknown', [$value]);
        $warning     = static function (string $message): void {};

        $invoker     = mock(FunctionInvokerInterface::class);
        $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(static function (
            SassFunctionRef $reference,
            ResolvedCallArguments $arguments,
            Environment $env,
            int $line,
            ?Closure $logWarning,
        ) use ($environment, $value, $warning): bool {
            expect($reference->name)->toBe('unknown')
                ->and($reference->module)->toBeNull()
                ->and($reference->capturedScope)->toBeNull()
                ->and($reference->lockedDefinition)->toBeNull()
                ->and($reference->builtinBinding)->toBeNull()
                ->and($reference->css)->toBeFalse()
                ->and($arguments->positional)->toBe([$value])
                ->and($arguments->named)->toBe([])
                ->and($env)->toBe($environment)
                ->and($line)->toBe(17)
                ->and($logWarning)->toBe($warning);

            return true;
        })->andReturn($result);

        $context = new BuiltinCallContext(
            $environment,
            $registry,
            $warning,
            callLine: 17,
            functionInvoker: $invoker,
        );

        expect($module->call(
            'call',
            [new SassString('unknown', $quoted), $value],
            [],
            $context,
        ), )->toBe($result);
    })->with([false, true]);

    it(
        'requires invocation services for string names before attempting builtins',
        function (bool $withEnvironment, bool $builtin) {
            $module  = new SassMetaModule();

            $invoker = mock(FunctionInvokerInterface::class);
            $invoker->shouldNotReceive('invokeFunctionReference');

            $context = new BuiltinCallContext(
                $withEnvironment ? new Environment() : null,
                new FunctionRegistry(),
                functionInvoker: $withEnvironment ? null : $invoker,
            );

            expect(fn() => $module->call(
                'call',
                [
                    new SassString($builtin ? 'length' : 'unknown'),
                ],
                [],
                $context,
            ), )
                ->toThrow(
                    LogicException::class,
                    'meta.call requires a function invocation context.',
                );
        },
    )->with([false, true])->with([false, true]);
});
