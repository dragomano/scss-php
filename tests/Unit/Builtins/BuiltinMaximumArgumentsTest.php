<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\BuiltinArgumentBinder;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Builtins\SassStringModule;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Builtin positional argument limit binding', function () {
    it(
        'counts ready values without inspecting or changing them',
        function (Closure $create, bool $keywords) {
            $module = new SassMetaModule();
            $value  = $create();

            foreach (['content-exists' => 0, 'type-of' => 1, 'get-function' => 3] as $name => $maximum) {
                $positional    = array_fill(
                    0,
                    $maximum + 1,
                    $value,
                );
                $named         = $keywords ? ['extra' => $value] : [];
                $snapshot      = $positional;
                $namedSnapshot = $named;
                $kind          = $keywords ? ' positional' : '';
                $suffix        = $maximum === 1 ? '' : 's';
                $actual        = $maximum + 1;
                $verb          = $actual  === 1 ? 'was' : 'were';

                expect(fn() => $module->call($name, $positional, $named))->toThrow(
                    TooManyArgumentsException::class,
                    "Only $maximum$kind argument$suffix allowed, but $actual $verb passed.",
                );
                expect($positional)->toBe($snapshot);
                expect($named)->toBe($namedSnapshot);
            }

            expect($module->call('type-of', [], ['value' => $value]))->toBeInstanceOf(
                SassString::class,
            );
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ])->with([false, true]);

    it('distinguishes zero parameters, no signature and a variadic tail', function () {
        $value = new SassNumber(1);
        $tail = new SassNumber(2);

        expect(fn() => BuiltinArgumentBinder::bind([$value], [], []))
            ->toThrow(
                TooManyArgumentsException::class,
                'Only 0 arguments allowed, but 1 was passed.',
            )
            ->and(BuiltinArgumentBinder::bind([$value], [], null)->validatedPositional())->toBe(
                [$value],
            )
            ->and(BuiltinArgumentBinder::bind(
                [$value, $tail],
                [],
                ['first' => true],
                variadic: true,
            )->validatedPositional(), )
            ->toBe([$value, $tail]);
    });

    it('preserves missing and duplicate priority before the maximum', function () {
        $module = new SassStringModule();
        $value  = new SassString('ready');

        expect(fn() => $module->call(
            'insert',
            [1 => $value, 2 => $value, 3 => $value, 4 => $value],
            [],
        ), )
            ->toThrow(MissingArgumentException::class, 'Missing argument $string.');
        expect(fn() => $module->call(
            'length',
            [
                $value,
                $value,
            ],
            ['string' => $value, 'extra' => $value],
        ), )
            ->toThrow(
                DuplicateArgumentException::class,
                'Argument $string was passed both by position and by name.',
            );
    });

    it('checks required positions when the argument count matches', function () {
        $first      = SassNull::instance();
        $second     = new SassNumber(2);
        $parameters = ['first' => true, 'second' => true];

        $bound = BuiltinArgumentBinder::bind([$first, $second], [], $parameters);

        expect($bound->validatedPositional())->toBe([$first, $second]);
        expect(
            fn() => BuiltinArgumentBinder::bind([0 => $first, 2 => $second], [], $parameters),
        )
            ->toThrow(MissingArgumentException::class, 'Missing argument $second.');
    });

    it('preserves sparse optional binding and supplied value identity', function () {
        $module = new SassStringModule();
        $string = new SassString('abcd');
        $start  = new SassNumber(2);
        $end    = new SassNumber(3);
        $named  = ['end-at' => $end, 'start-at' => $start];

        expect($module->call('slice', [$string], $named)->value)->toBe('bc');
        expect($named)->toBe(['end-at' => $end, 'start-at' => $start]);
        expect($module->call('slice', [$string, $start, $end], [])->value)->toBe('bc');
    });

    it(
        'preserves unknown function dispatch with extra positional values',
        function (string $class) {
            expect(fn() => (new $class())->call(
                'missing',
                [
                    SassNull::instance(),
                    SassBoolean::fromBool(false),
                ],
                [],
            ), )
                ->toThrow(UnknownSassFunctionException::class);
        },
    )->with([SassStringModule::class, SassMetaModule::class]);
});
