<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMapModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Map type validation', function () {
    it('validates variadic map heads before unknown names without changing inputs', function (
        string $name,
        Closure $create,
    ) {
        $module     = new SassMapModule();
        $map        = $create();
        $key        = new SassString('key');
        $positional = [$map, $key];
        $named      = ['extra' => SassNull::instance()];
        $context    = new BuiltinCallContext(builtinDisplayName: 'map.' . $name);

        expect(fn() => $module->call($name, $positional, $named, $context))
            ->toThrow(InvalidArgumentTypeException::class);
        expect($positional)->toBe([$map, $key]);
        expect($named)->toHaveKey('extra');
        expect(fn() => $module->call($name, [new SassMap([]), $key], $named, $context))
            ->toThrow(UnknownParameterException::class, 'No parameter named $extra.');
    })->with(['get', 'has-key', 'deep-remove', 'remove'])->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it(
        'keeps structural parameter errors ahead of variadic head types',
        function (string $name) {
            $module = new SassMapModule();
            $map    = SassBoolean::fromBool(false);
            $key    = new SassString('key');

            expect(fn() => $module->call($name, [$map], ['extra' => $key]))
                ->toThrow(MissingArgumentException::class, 'Missing argument $key.');
            expect(fn() => $module->call($name, [$map, $key], ['map' => $map]))
                ->toThrow(DuplicateArgumentException::class);
        },
    )->with(['get', 'has-key', 'deep-remove']);

    it('keeps unknown names ahead of fixed map type checks', function (string $name) {
        $module     = new SassMapModule();
        $positional = [SassBoolean::fromBool(false)];

        if ($name === 'deep-merge') {
            $positional[] = SassNull::instance();
        }

        expect(fn() => $module->call($name, $positional, ['extra' => SassNull::instance()]))
            ->toThrow(UnknownParameterException::class, 'No parameter named $extra.');
        expect(fn() => $module->call($name, $positional, []))
            ->toThrow(InvalidArgumentTypeException::class);
    })->with(['keys', 'values', 'deep-merge']);

    it(
        'checks the merge tail map after required operands and before unknown names',
        function (Closure $create) {
            $module  = new SassMapModule();
            $map     = new SassMap([]);
            $key     = new SassString('key');
            $tail    = $create();
            $named   = ['extra' => SassNull::instance()];
            $context = new BuiltinCallContext(builtinDisplayName: 'map.merge');

            expect(fn() => $module->call('merge', [$map, $key, $tail], $named, $context))
                ->toThrow(InvalidArgumentTypeException::class);
            expect(fn() => $module->call('merge', [$map, $tail], $named, $context))
                ->toThrow(BuiltinArgumentException::class, 'Expected $args to contain a map.');
            expect(fn() => $module->call('merge', [$map, $key, $map], $named, $context))
                ->toThrow(UnknownParameterException::class);
            expect($module->call('merge', [$map, $key, $map], [], $context))->toBeInstanceOf(
                SassMap::class,
            );
            expect($map->pairs)->toBe([]);
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);
});
