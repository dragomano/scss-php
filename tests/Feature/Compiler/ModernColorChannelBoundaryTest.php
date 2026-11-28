<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Modern color channel boundaries', function () {
    it(
        'rejects invalid channel types before deferring symbolic alpha',
        function (string $name, string $channel) {
            $prefix = $name === 'color' ? 'srgb 0.1 0.2' : '50 10';

            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:meta"; a {value: ' . $name . '(' . $prefix . ' ' . $channel . ' / var(--a));}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color'])->with(
        ['"none"', 'true', 'foo', 'foo()', 'red', '()', 'meta.get-function("rgb")'],
    );

    it(
        'validates resolved alpha before deferring symbolic channels',
        function (string $name, string $alpha) {
            $prefix = $name === 'color' ? 'srgb 0.1 0.2' : '50 10';

            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $name . '(' . $prefix . ' var(--c) / ' . $alpha . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color'])->with(
        ['1px', '"none"', 'null', 'red', 'true'],
    );

    it(
        'keeps calculation-only alpha outside special alpha substitution',
        function (string $name, string $alpha) {
            $prefix = $name === 'color' ? 'srgb 0.1 0.2 0.3' : '50 10 20';

            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $name . '(' . $prefix . ' / ' . $alpha . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color'])->with(
        ['round(var(--x))', 'abs(var(--x))', 'sqrt(var(--x))', 'calc-size(any, size)'],
    );

    it(
        'validates a calculation before slash as a symbolic division operand',
        function (string $name, string $alpha) {
            $prefix = $name === 'color' ? 'srgb 0.1 0.2' : '50 10';

            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $name . '(' . $prefix . ' round(var(--x)) / ' . $alpha . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color'])->with(['.5', 'none', 'var(--a)']);

    it(
        'preserves valid modern symbolic CSS operands',
        function (string $expression, string $expected) {
            expect((new Compiler())->compileString('a {value: ' . $expression . ';}'))
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with([
        ['lab(50 10 none / calc(1px * 1px))', 'lab(50 10 none/calc(1px * 1px))'],
        [
            'color(srgb .1 .2 none / calc(1px / 1s))',
            'color(srgb 0.1 0.2 none / calc(1px / 1s))',
        ],
        ['lab(50 10 round(var(--x)))', 'lab(50 10 round(var(--x)))'],
        ['lab(round(var(--x)) 10 20 / .5)', 'lab(round(var(--x)) 10 20/0.5)'],
        ['lab(50 round(var(--x)) 20 / none)', 'lab(50 round(var(--x)) 20/none)'],
        [
            'color(srgb round(var(--x)) .2 .3 / var(--a))',
            'color(srgb round(var(--x)) 0.2 0.3 / var(--a))',
        ],
        ['color(srgb .1 .2 abs(var(--x)))', 'color(srgb 0.1 0.2 abs(var(--x)))'],
        [
            'oklab(.5 .1 if(style(--x: y): 1; else: 2))',
            'oklab(0.5 0.1 if(style(--x: y): 1; else: 2))',
        ],
        ['lab(var(--all))', 'lab(var(--all))'],
        ['color(attr(x))', 'color(attr(x))'],
    ]);

    it(
        'requires an unquoted known color space before channel expansion',
        function (string $description) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: color(' . $description . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(
        ['"srgb" var(--all)', 'blah var(--all)', '10 var(--all)', 'env(x)', 'calc(var(--x))'],
    );

    it('rejects quoted from as a relative color introducer', function (string $name) {
        expect(
            fn() => (new Compiler())->compileString(
                'a {value: ' . $name . '("from" red l a b);}',
            ),
        )
            ->toThrow(SassArgumentException::class);
    })->with(['lab', 'lch', 'oklab', 'oklch', 'color']);
});
