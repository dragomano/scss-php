<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvokerInterface;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Meta call head and keyword boundary', function () {
    it(
        'passes ready keywords to a locked user function without normalizing them',
        function (bool $namedHead, bool $numeric) {
            $module      = new SassMetaModule();
            $environment = new Environment();
            $registry    = new FunctionRegistry();
            $definition  = new CallableDefinition(
                [],
                [],
                $environment->getCurrentScope(),
                1,
            );
            $reference   = new SassFunctionRef('saved', lockedDefinition: $definition);
            $value       = new SassString('#{$not_evaluated}', true);
            $name        = $numeric ? 1 : 'raw_name';
            $keywords    = [$name => $value];
            $input       = $namedHead ? ['function' => $reference] + $keywords : $keywords;
            $positional  = $namedHead ? [] : [$reference, $value];
            $result      = SassBoolean::fromBool(false);

            $invoker = mock(FunctionInvokerInterface::class);
            $invoker->shouldReceive('invokeFunctionReference')->once()->withArgs(function (
                SassFunctionRef $function,
                ResolvedCallArguments $arguments,
                Environment $env,
                int $line,
            ) use ($reference, $keywords, $environment, $namedHead, $value): bool {
                expect($function)->toBe($reference)
                    ->and($arguments->named)->toBe($keywords)
                    ->and($arguments->positional)->toBe($namedHead ? [] : [$value])
                    ->and($env)->toBe($environment)
                    ->and($line)->toBe(17);

                return true;
            })->andReturn($result);

            $context = new BuiltinCallContext(
                $environment,
                $registry,
                callLine: 17,
                functionInvoker: $invoker,
            );

            expect($module->call('call', $positional, $input, $context))->toBe($result)
                ->and($input)->toBe(
                    $namedHead ? ['function' => $reference] + $keywords : $keywords,
                );
        },
    )->with([false, true])->with([false, true]);

    it(
        'rejects a duplicate function head before looking at forwarded keywords',
        function (bool $same) {
            $module    = new SassMetaModule();
            $reference = new SassFunctionRef('f');
            $other     = $same ? $reference : new SassFunctionRef('g');
            $context   = new BuiltinCallContext(new Environment(), new FunctionRegistry());

            expect(fn() => $module->call(
                'call',
                [
                    $reference,
                ],
                ['function' => $other, 1 => SassNull::instance()],
                $context,
            ), )
                ->toThrow(
                    DuplicateArgumentException::class,
                    'Argument $function was passed both by position and by name.',
                );
        },
    )->with([false, true]);

    it(
        'rejects numeric keys at fixed builtin boundaries with a Sass error',
        function (string $module, string $function, Closure $create) {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:' . $module, $module);

            expect(fn() => $registry->tryCall(
                $module . '.' . $function,
                new ResolvedCallArguments([
                    $create(),
                ], [1 => SassBoolean::fromBool(false)]),
            ), )->toThrow(UnknownParameterException::class, 'No parameter named $1.');
        },
    )->with([
        ['math', 'abs', fn(): SassValue => new SassNumber(-2)],
        ['string', 'length', fn(): SassValue => new SassString('x')],
        ['list', 'length', fn(): SassValue => new SassList([new SassNumber(1)])],
        ['map', 'keys', fn(): SassValue => new SassMap([])],
        ['selector', 'parse', fn(): SassValue => new SassString('.x')],
        ['meta', 'inspect', fn(): SassValue => SassBoolean::fromBool(false)],
        ['color', 'red', fn(): SassValue => new SassString('red')],
    ]);

    it('can call another function after an invocation failure on the same module', function () {
        $module      = new SassMetaModule();
        $environment = new Environment();
        $registry    = new FunctionRegistry();
        $reference   = new SassFunctionRef('saved', lockedDefinition: new CallableDefinition(
            [],
            [],
            $environment->getCurrentScope(),
            1,
        ));
        $invoker     = mock(FunctionInvokerInterface::class);
        $result      = new SassNumber(7);

        $invoker->shouldReceive('invokeFunctionReference')->once()->ordered()->andThrow(
            new LogicException('body failed'),
        );
        $invoker->shouldReceive('invokeFunctionReference')->once()->ordered()->andReturn(
            $result,
        );

        $context = new BuiltinCallContext(
            $environment,
            $registry,
            functionInvoker: $invoker,
        );

        expect(fn() => $module->call(
            'call',
            [$reference],
            [1 => SassNull::instance()],
            $context,
        ), )->toThrow(LogicException::class, 'body failed');
        expect($module->call(
            'call',
            [$reference],
            [1 => SassBoolean::fromBool(false)],
            $context,
        ), )->toBe($result);
    });
});
