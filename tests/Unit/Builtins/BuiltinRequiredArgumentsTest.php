<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMathModule;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Builtins\SassStringModule;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Builtin required argument binding', function () {
    it('treats ready falsy values as supplied', function (Closure $create) {
        $module = new SassMetaModule();
        $value  = $create();
        $named  = ['value' => $value];

        expect($module->call('inspect', [], $named))->toBeInstanceOf(SassString::class);
        expect($named)->toBe(['value' => $value]);
    })->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('')],
    ]);

    it(
        'validates missing parameters before inspecting supplied values or unknown names',
        function (Closure $create) {
            $module = new SassMathModule();
            $value  = $create();
            $named  = ['exponent' => $value, 'extra' => $value];

            expect(fn() => $module->call('pow', [], $named))
                ->toThrow(MissingArgumentException::class, 'Missing argument $base.');
            expect($named)->toBe(['exponent' => $value, 'extra' => $value]);
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it('uses declared parameter order for missing and duplicate errors', function () {
        $module = new SassStringModule();
        $value  = new SassString('raw');

        expect(fn() => $module->call('insert', [1 => $value], ['insert' => $value]))
            ->toThrow(MissingArgumentException::class, 'Missing argument $string.');
        expect(fn() => $module->call('insert', [$value, $value], ['insert' => $value]))
            ->toThrow(
                DuplicateArgumentException::class,
                'Argument $insert was passed both by position and by name.',
            );
    });

    it('preserves literal keyword spelling and input identity', function (bool $reverse) {
        $module   = new SassStringModule();
        $first    = new SassNumber(2);
        $second   = new SassNumber(3);
        $named    = $reverse ? ['start-at' => $first, 'start_at' => $second] : ['start_at' => $first, 'start-at' => $second];
        $snapshot = $named;

        expect(fn() => $module->call('slice', [new SassString('abcd')], $named))
            ->toThrow(UnknownParameterException::class, 'No parameter named $start_at.');
        expect($named)->toBe($snapshot);
    })->with([false, true]);

    it('still validates a supplied calculation value', function () {
        expect(fn() => (new SassMetaModule())->call('calc-args', [new SassString('calc')], []))
            ->toThrow(MissingFunctionArgumentsException::class, 'a calculation function value');
    });

    it('still validates a supplied feature name', function () {
        expect(fn() => (new SassMetaModule())->call('feature-exists', [new SassNumber(1)], []))
            ->toThrow(MissingFunctionArgumentsException::class, 'a feature name string');
    });

    it('preserves unit validation after required binding', function (string $name) {
        expect(fn() => (new SassMathModule())->call($name, [new SassNumber(1, 'px')], []))
            ->toThrow(MissingFunctionArgumentsException::class, 'a unitless number');
    })->with(['acos', 'asin', 'atan', 'log']);
});
