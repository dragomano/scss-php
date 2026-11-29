<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Keyword argument list query', function () {
    it(
        'rejects other value families and recovers without changing the input',
        function (Closure $create, string $type) {
            $module   = new SassMetaModule();
            $value    = $create();
            $snapshot = serialize($value);
            $context  = new BuiltinCallContext(builtinDisplayName: 'meta.keywords');

            expect(fn() => $module->call('keywords', [$value], [], $context))
                ->toThrow(
                    InvalidArgumentTypeException::class,
                    'meta.keywords() expects arglist, got ' . $type . '.',
                );
            expect(serialize($value))->toBe($snapshot);
            $result = $module->call(
                'keywords',
                [new SassArgumentList()],
                [],
                $context,
            );
            expect($result)->toBeInstanceOf(SassMap::class);
            /** @var SassMap $result */
            expect($result->pairs)->toBe([]);
        },
    )->with([
        [fn(): SassValue => SassNull::instance(), 'null'],
        [fn(): SassValue => SassBoolean::fromBool(false), 'bool'],
        [fn(): SassValue => new SassNumber(0), 'number'],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true), 'string'],
        [fn(): SassValue => new SassList([]), 'list'],
        [fn(): SassValue => new SassList([new SassNumber(1)]), 'list'],
        [fn(): SassValue => new SassMap([]), 'map'],
        [fn(): SassValue => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => SassNull::instance()]]), 'map'],
        [fn(): SassValue => new SassColor('rgb', [17.0, 34.0, 51.0]), 'color'],
        [fn(): SassValue => new SassCalculation('calc'), 'calculation'],
        [fn(): SassValue => new SassFunctionRef('f'), 'function'],
    ]);

    it(
        'retains keyword names order and value identity without including positional items',
        function (Closure $create) {
            $value      = $create();
            $positional = new SassNumber(4);
            $keywords   = ['raw_name' => $value, 1 => $value, '01' => $value];
            $arguments  = new SassArgumentList(
                [$positional],
                'space',
                true,
                $keywords,
            );
            $result     = (new SassMetaModule())->call(
                'keywords',
                [$arguments],
                [],
            );

            expect($result)->toBeInstanceOf(SassMap::class);
            /** @var SassMap $result */
            expect(array_map(fn(array $pair): string => $pair['key']->value, $result->pairs))
                ->toBe(['raw_name', '1', '01']);
            expect(array_map(fn(array $pair): SassValue => $pair['value'], $result->pairs))
                ->toBe([$value, $value, $value]);
            expect($arguments->items)->toBe([$positional]);
            expect($arguments->keywords)->toBe($keywords);
            expect($arguments->separator)->toBe('space');
            expect($arguments->bracketed)->toBeTrue();
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);
});
