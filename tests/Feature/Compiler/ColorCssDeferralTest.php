<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

use function str_replace;
use function str_starts_with;

describe('Color CSS argument deferral', function () {
    it(
        'preserves symbolic comma channel divisions',
        function (string $function, string $channel) {
            $prefix     = str_starts_with($function, 'rgb') ? '10, 20' : '210, 50%';
            $expression = $function . '(' . $prefix . ', ' . $channel . ' / .5)';
            $expected   = $function . '(' . $prefix . ', ' . $channel . '/0.5)';

            expect((new Compiler())->compileString('a {value: ' . $expression . ';}'))
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla'])->with(
        ['var(--b)', 'env(x)', 'attr(x)', 'calc(var(--b))'],
    );

    it(
        'preserves a whole var channel expansion before reading alpha',
        function (string $function, string $tail, string $expected) {
            expect(
                (new Compiler())->compileString(
                    'a {value: ' . $function . '(var(--all) / ' . $tail . ');}',
                ),
            )
                ->toEqualCss("a {\n  value: $function(var(--all)/$expected);\n}");
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb'])->with([
        ['.5 / .2', '0.5/0.2'],
        ['calc(1px * 1px)', 'calc(1px * 1px)'],
        ['1px', '1px'],
        ['foo', 'foo'],
    ]);

    it(
        'rejects empty CSS operands before a symbolic comma call is emitted',
        function (string $function, string $arguments) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(' . $arguments . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla'])->with([
        '(), 20, 30, var(--a)', '10, (), 30, var(--a)', '10, 20, (), var(--a)',
    ]);

    it(
        'rejects empty RGB overload operands in positional and named forms',
        function (string $function, string $arguments) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(' . $arguments . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
        },
    )->with(['rgb', 'rgba'])->with([
        '(), var(--a)', 'var(--c), ()', '$color: (), $alpha: attr(x)', '$color: var(--c), $alpha: ()',
    ]);

    it(
        'validates an empty alpha even when all channels come from var',
        function (string $function) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(var(--all) / ());}',
                ),
            )
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb']);

    it(
        'rejects invalid CSS values inside symbolic slash operands',
        function (string $operand, string $template) {
            $expression = str_replace(
                'OPERAND',
                $operand,
                $template,
            );

            expect(fn() => (new Compiler())->compileString('a {value: ' . $expression . ';}'))
                ->toThrow(SassArgumentException::class);
        },
    )->with(['()', '(x: y)', '(var(--x) / ())'])->with([
        'rgb(var(--all) / OPERAND / .2)',
        'rgb(10, 20, var(--b) / OPERAND)',
        'rgb(var(--all) / .5 / OPERAND)',
        'rgb(10 20 (var(--b) / OPERAND))',
        'rgba(red, var(--a) / OPERAND)',
    ]);

    it('keeps null and bracketed empty lists distinct from invalid CSS operands', function () {
        expect(
            (new Compiler())->compileString(
                'a {bracketed: rgb(var(--c), []); empty: rgba(var(--c), null);}',
            ),
        )
            ->toEqualCss(/** @lang text */ <<<'CSS'
            a {
              bracketed: rgb(var(--c), []);
              empty: rgba(var(--c), );
            }
            CSS);
    });
});
