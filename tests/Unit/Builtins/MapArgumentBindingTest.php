<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMapModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Map overload argument binding', function () {
    it(
        'binds named values to the short signature without changing ready inputs',
        function (Closure $create) {
            $module = new SassMapModule();
            $map    = new SassMap([]);
            $key    = new SassString('key');
            $value  = $create();
            $named  = ['value' => $value, 'key' => $key];
            $result = $module->call(
                'set',
                [$map],
                $named,
            );

            expect($result)->toBeInstanceOf(SassMap::class);
            /** @var SassMap $result */
            expect($result->pairs[0]['key'])->toBe($key);
            expect($result->pairs[0]['value'])->toBe($value);
            expect($named)->toBe(['value' => $value, 'key' => $key]);
            expect($map->pairs)->toBe([]);
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('')],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it('treats a named tail as unknown in the variadic signature', function (Closure $create) {
        $module     = new SassMapModule();
        $map        = new SassMap([]);
        $first      = new SassString('first');
        $second     = new SassString('second');
        $value      = $create();
        $positional = [$map, $first, $second];
        $named      = ['value' => $value];

        expect(fn() => $module->call('set', $positional, $named))
            ->toThrow(UnknownParameterException::class, 'No parameter named $value.');
        expect($positional)->toBe([$map, $first, $second]);
        expect($named)->toBe(['value' => $value]);
        expect($module->call('remove', [$map], []))->toBe($map);
    })->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it('checks required positional operands before unknown names', function (
        string $name,
        string $tail,
        bool $hasKey,
    ) {
        $module     = new SassMapModule();
        $map        = new SassMap([]);
        $positional = $hasKey ? [$map, new SassString('key')] : [$map];
        $named      = ['extra' => SassNull::instance()];
        $snapshot   = $positional;

        expect(fn() => $module->call($name, $positional, $named))
            ->toThrow(
                BuiltinArgumentException::class,
                'Expected $args to contain a ' . $tail . '.',
            );
        expect($positional)->toBe($snapshot);
    })->with([
        ['merge', 'key', false],
        ['merge', 'map', true],
        ['set', 'key', false],
        ['set', 'value', true],
    ]);

    it(
        'keeps fixed head errors ahead of variadic operand errors',
        function (string $name, string $head) {
            $module = new SassMapModule();
            $map    = new SassMap([]);

            expect(fn() => $module->call($name, [], ['extra' => SassNull::instance()]))
                ->toThrow(MissingArgumentException::class, 'Missing argument $' . $head . '.');
            expect(fn() => $module->call($name, [$map, new SassString('key')], [$head => $map]))
                ->toThrow(
                    DuplicateArgumentException::class,
                    'Argument $' . $head . ' was passed both by position and by name.',
                );
        },
    )->with([['merge', 'map1'], ['set', 'map']]);

    it('stores the final positional value at a nested path', function () {
        $map        = new SassMap([]);
        $first      = new SassString('first');
        $second     = new SassString('second');
        $value      = SassBoolean::fromBool(false);
        $positional = [$map, $first, $second, $value];
        $result     = (new SassMapModule())->call(
            'set',
            $positional,
            [],
        );

        expect($result)->toBeInstanceOf(SassMap::class);
        /** @var SassMap $result */
        $nested = $result->pairs[0]['value'];
        expect($nested)->toBeInstanceOf(SassMap::class);
        /** @var SassMap $nested */
        expect($nested->pairs[0]['value'])->toBe($value);
        expect($positional)->toBe([$map, $first, $second, $value]);
        expect($map->pairs)->toBe([]);
    });
});
