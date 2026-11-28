<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Resolved spread arguments', function () {
    it(
        'holds ready values and literal names without normalization',
        function (string $separator) {
            $first = SassNull::instance();
            $last = new SassString('#{$not_evaluated}', true);
            $named = ['raw_name' => $last, 'raw-name' => $last, 1 => $first, '01' => $last];
            $resolved = new ResolvedCallArguments(
                [$last],
                $named,
                $separator,
            );

            expect($resolved->positional)->toBe([$last])
                ->and($resolved->named)->toBe($named)
                ->and($resolved->separator)->toBe($separator);
        },
    )->with(['space', 'comma', '/']);

    it(
        'extracts positional items and keywords from argument lists without wrappers',
        function () {
            $first     = new SassString('alpha');
            $second    = new SassString('beta');
            $value     = new SassString('red');
            $arguments = new SassArgumentList(
                [
                    $first,
                    $second,
                ],
                'space',
                true,
                ['tone' => $value],
            );
            $resolved  = ResolvedCallArguments::fromSpreadValue($arguments);

            expect($resolved->positional)->toBe([$first, $second]);
            expect($resolved->named)->toBe(['tone' => $value]);
            expect($resolved->separator)->toBe('space');
            expect($arguments->keywords)->toBe(['tone' => $value]);
        },
    );

    it('extracts map keywords and rejects non-string keys', function () {
        $value    = new SassNumber(10);
        $resolved = ResolvedCallArguments::fromSpreadValue(new SassMap([
            ['key' => new SassString('width'), 'value' => $value],
        ]));

        expect($resolved->positional)->toBe([]);
        expect($resolved->named)->toBe(['width' => $value]);
        expect(fn() => ResolvedCallArguments::fromSpreadValue(new SassMap([
            ['key' => new SassNumber(1), 'value' => new SassString('bad')],
        ])))->toThrow(
            SassErrorException::class,
            'Keyword argument names from spread maps must be strings',
        );
    });

    it('returns scalar spread values unchanged as one positional argument', function () {
        $value    = new SassString('single');
        $resolved = ResolvedCallArguments::fromSpreadValue($value);

        expect($resolved->positional)->toBe([$value]);
        expect($resolved->named)->toBe([]);
        expect($resolved->separator)->toBe('comma');
    });

    it('preserves literal and PHP numeric names and the last supplied value', function () {
        $first = SassNull::instance();
        $last  = new SassNumber(2);
        $map   = new SassMap([
            ['key' => new SassString('raw_name'), 'value' => $first],
            ['key' => new SassString('raw-name'), 'value' => $last],
            ['key' => new SassString('1'), 'value' => $first],
            ['key' => new SassString('01'), 'value' => $last],
            ['key' => new SassString('raw_name'), 'value' => $last],
        ]);

        expect(ResolvedCallArguments::fromSpreadValue($map)->named)
            ->toBe(['raw_name' => $last, 'raw-name' => $last, 1 => $first, '01' => $last]);
        expect($map->pairs)->toHaveCount(5);
    });

    it(
        'retains list separators and explicit argument-list keywords',
        function (string $separator) {
            $last = new SassNumber(2);
            $items = [$last];
            $list = ResolvedCallArguments::fromSpreadValue(new SassList($items, $separator));
            $arguments = ResolvedCallArguments::fromSpreadValue(new SassArgumentList(
                $items,
                $separator,
                false,
                ['tone' => $last],
            ), );

            expect($list->positional)->toBe([$last])
                ->and($list->named)->toBe([])
                ->and($list->separator)->toBe($separator)
                ->and($arguments->positional)->toBe([$last])
                ->and($arguments->named)->toBe(['tone' => $last])
                ->and($arguments->separator)->toBe($separator);
        },
    )->with(['space', 'comma', '/']);

    it(
        'returns empty positional and keyword collections for empty containers',
        function (Closure $create) {
            $resolved = ResolvedCallArguments::fromSpreadValue($create());

            expect($resolved->positional)->toBe([]);
            expect($resolved->named)->toBe([]);
        },
    )->with([
        [fn(): SassValue => new SassList([])],
        [fn(): SassValue => new SassArgumentList()],
        [fn(): SassValue => new SassMap([])],
    ]);
});
