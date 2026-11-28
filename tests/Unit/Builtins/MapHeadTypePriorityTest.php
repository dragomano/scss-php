<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMapModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Map head type priority', function () {
    it('checks the bound head type before missing tail or unknown names', function (
        string $name,
        string $head,
        Closure $create,
    ) {
        $module     = new SassMapModule();
        $value      = $create();
        $context    = new BuiltinCallContext(builtinDisplayName: 'map.' . $name);
        $named      = ['extra' => SassNull::instance()];
        $positional = [$value];

        expect(fn() => $module->call($name, $positional, $named, $context))
            ->toThrow(InvalidArgumentTypeException::class);
        expect(fn() => $module->call($name, [], [$head => $value], $context))
            ->toThrow(InvalidArgumentTypeException::class);
        expect($positional)->toBe([$value]);
        expect($named)->toHaveKey('extra');
        expect(fn() => $module->call($name, [new SassMap([])], [], $context))
            ->toThrow(BuiltinArgumentException::class, 'Expected $args to contain a key.');
    })->with([['merge', 'map1'], ['set', 'map']])->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it(
        'keeps structural head errors before type validation',
        function (string $name, string $head) {
            $module = new SassMapModule();
            $value  = SassBoolean::fromBool(false);

            expect(fn() => $module->call($name, [], ['extra' => $value]))
                ->toThrow(MissingArgumentException::class, 'Missing argument $' . $head . '.');
            expect(fn() => $module->call(
                $name,
                [$value, new SassString('key')],
                [$head => $value],
            ), )
                ->toThrow(
                    DuplicateArgumentException::class,
                    'Argument $' . $head . ' was passed both by position and by name.',
                );
        },
    )->with([['merge', 'map1'], ['set', 'map']]);
});
