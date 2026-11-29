<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\SassArgumentException;

use function implode;
use function str_starts_with;

describe('Color compound division', function () {
    it(
        'preserves symbolic compound divisions in legacy channel lists',
        function (string $function, string $tail, string $expectedTail, bool $comma) {
            $prefix   = str_starts_with($function, 'rgb') ? ['10', '20'] : ['210', '50%'];
            $input    = $function . '(' . implode(' ', $prefix) . ' ' . $tail . ')';
            $expected = $function . '(' . implode(
                $comma ? ', ' : ' ',
                $prefix,
            ) . ($comma ? ', ' : ' ') . $expectedTail . ')';

            expect((new Compiler())->compileString('a {value: ' . $input . ';}'))
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla'])->with([
        ['none / calc(1px * 1px)', 'none, calc(1px * 1px)', true],
        ['var(--c) / calc(1px * 1px)', 'var(--c), calc(1px * 1px)', true],
        ['calc(1px * 1px) / none', 'calc(1px * 1px), none', true],
        ['"none" / calc(1px / 1s)', '"none"/calc(1px / 1s)', false],
        ['true / calc(1px / 1s)', 'true/calc(1px / 1s)', false],
        ['[1] / calc(1px / 1s)', '[1]/calc(1px / 1s)', false],
        ['calc(1px / 1s) / "none"', 'calc(1px / 1s)/"none"', false],
        ['calc(1px / 1s) / red', 'calc(1px / 1s)/red', false],
    ]);

    it(
        'retains numeric compound alpha unit validation',
        function (string $function, string $alpha) {
            $prefix = str_starts_with($function, 'rgb') ? '10 20 30' : '210 50% 40%';

            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $function . '(' . $prefix . ' / ' . $alpha . ');}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla'])->with(['calc(1px * 1px)', 'calc(1px / 1s)']);

    it(
        'keeps invalid product operands and color division out of CSS deferral',
        function (string $arguments) {
            expect(
                fn() => (new Compiler())->compileString('a {value: rgb(' . $arguments . ');}'),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with([
        '10 20 "none" / calc(1px * 1px)',
        '10 20 red / calc(1px / 1s)',
        '10 20 lab(50 10 20) / calc(1px / 1s)',
        '10 20 calc(1px * 1px) / "none"',
        'calc(1px * 1px) 20 none / .5',
    ]);

    it(
        'rejects callable and module operands before compound CSS deferral',
        function (string $operand) {
            $source = '@use "sass:meta"; @mixin x() {} a {value: rgb(10 ' . $operand . ' none / calc(1px / 1s));}';

            expect(fn() => (new Compiler())->compileString($source))->toThrow(
                InvalidCssValueException::class,
            );
        },
    )->with(['meta.get-function("rgb")', 'meta.get-mixin("x")', 'meta.get-module("meta")']);

    it('keeps HWB compound results on the existing CSS path', function () {
        expect(
            (new Compiler())->compileString('a {value: hwb(210 20% none / calc(1px * 1px));}'),
        )
            ->toEqualCss(/** @lang text */ <<<'CSS'
            a {
              value: hwb(210 20% none/calc(1px * 1px));
            }
            CSS);
    });
});
