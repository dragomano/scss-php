<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Builtin unknown keywords', function () {
    it(
        'rejects unknown keywords before the operation and can reuse the registry',
        function (string $module, string $function, Closure $argument, Closure $keyword) {
            $registry = new FunctionRegistry();
            $registry->registerUse('sass:' . $module, $module);

            $value = $keyword();
            $positional = [$argument()];
            $arguments = new ResolvedCallArguments($positional, ['extra' => $value]);

            expect(fn() => $registry->tryCall($module . '.' . $function, $arguments))
                ->toThrow(UnknownParameterException::class, 'No parameter named $extra.');
            expect($arguments->named)->toBe(['extra' => $value]);
            expect($registry->tryCall($module . '.' . $function, new ResolvedCallArguments(
                $positional,
                [],
            )), )->toBeInstanceOf(SassValue::class);
        },
    )->with([
        ['math', 'abs', fn(): SassValue => new SassNumber(-2)],
        ['string', 'length', fn(): SassValue => new SassString('abc')],
        ['list', 'length', fn(): SassValue => new SassList([new SassNumber(1)])],
        ['map', 'keys', fn(): SassValue => new SassMap([])],
        ['selector', 'parse', fn(): SassValue => new SassString('.x')],
        ['meta', 'inspect', fn(): SassValue => SassBoolean::fromBool(false)],
    ])->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('')],
    ]);

    it(
        'collects mixed unknown names in input order without mutating ready values',
        function () {
            $module = new SassMetaModule();
            $value  = new SassString('#{$not_evaluated}', true);
            $named  = ['raw_name' => $value, 1 => $value, '01' => $value];

            expect(fn() => $module->call('inspect', [SassBoolean::fromBool(false)], $named))
                ->toThrow(
                    UnknownParameterException::class,
                    'No parameters named $raw_name, $1 or $01.',
                );
            expect($named)->toBe(['raw_name' => $value, 1 => $value, '01' => $value]);
        },
    );

    it(
        'keeps a known duplicate ahead of unknown names in either input order',
        function (bool $unknownFirst, Closure $create) {
            $module = new SassMetaModule();
            $value  = $create();
            $named  = $unknownFirst ? ['extra' => $value, 'value' => $value] : ['value' => $value, 'extra' => $value];

            expect(fn() => $module->call('inspect', [$value], $named))
                ->toThrow(
                    DuplicateArgumentException::class,
                    'Argument $value was passed both by position and by name.',
                );
        },
    )->with([false, true])->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('')],
    ]);
});
