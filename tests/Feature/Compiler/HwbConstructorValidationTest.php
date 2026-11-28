<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('HWB constructor input validation', function () {
    it(
        'requires percentages in resolved whiteness and blackness channels',
        function (string $expression, string $channel) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {value: ' . $expression . ';}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class, '$' . $channel . ': Expected');
        },
    )->with([
        ['hwb(210 20 40%)', 'whiteness'], ['hwb(210 20% 40)', 'blackness'],
        ['hwb(none 20 40% / none)', 'whiteness'], ['hwb(210 none 40 / none)', 'blackness'],
        ['color.hwb(210, 20, 40%)', 'whiteness'], ['color.hwb(210, 20%, 40)', 'blackness'],
        ['color.hwb($hue: none, $whiteness: 20%, $blackness: 1deg)', 'blackness'],
        ['hwb(210 calc(infinity) 40%)', 'whiteness'],
    ]);

    it(
        'checks numeric alpha before channel units and CSS deferral',
        function (string $expression) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {value: ' . $expression . ';}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
        },
    )->with([
        'hwb(210 20 40 / .5px)', 'hwb(var(--h) 20 40% / .5px)', 'hwb(none 20% 40% / .5px)',
        'color.hwb(210, 20, var(--b), .5px)',
        'color.hwb($hue: 210, $whiteness: var(--w), $blackness: 40%, $alpha: .5px)',
    ]);

    it(
        'rejects invalid channel lists and alpha types even alongside CSS variables',
        function (string $expression) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {value: ' . $expression . ';}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with([
        'hwb([210 20% 40%])', 'hwb(())', 'hwb(210 20% 40% 50%)', 'hwb(210 20% 40% / .5 1px)',
        'hwb(210 20% 40% /)', 'hwb(210 "none" 40% / none)', 'hwb("none" var(--w) 40%)',
        'hwb(210 20% var(--b) / null)', 'hwb(210 20% 40% / "none")',
        'color.hwb(210, "none", var(--b), .5)',
    ]);

    it(
        'retains permitted CSS expansion and relative color syntax',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:color"; a {value: ' . $expression . ';}',
                ),
            )
                ->toEqualCss(/** @lang text */ "a {\n  value: $expected;\n}");
        },
    )->with([
        ['hwb(var(--h) 20 40% / .5)', 'hwb(var(--h) 20 40%/0.5)'],
        ['hwb(210 20 40% / var(--a))', 'hwb(210 20 40%/var(--a))'],
        ['color.hwb(var(--h), 20, 40%, .5)', 'hwb(var(--h) 20 40% / 0.5)'],
        ['hwb(from red h 1px b / 1px)', 'hwb(from red h 1px b/1px)'],
    ]);

    it(
        'preserves missing channels and evaluates channel division before final alpha',
        function () {
            $source = <<<'SCSS'
            @use "sass:color";
            $missing: hwb(none 20% 40% / none);
            a {
              hue-missing: color.is-missing($missing, "hue");
              alpha-missing: color.is-missing($missing, "alpha");
              whiteness: color.channel($missing, "whiteness");
              divided: hwb(210 20% 40% / .5 / .2);
              rgb: rgb(10 20 30 / .5 / .2);
              hsl: hsl(210 50% 40% / .5 / .2);
              named: color.hwb($hue: 210, $whiteness: 20%, $blackness: 40%, $alpha: 50%);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            a {
              hue-missing: true;
              alpha-missing: true;
              whiteness: 20%;
              divided: hsla(0, 0%, 20%, 0.2);
              rgb: rgba(10, 20, 60, 0.2);
              hsl: hsla(210, 50%, 80%, 0.2);
              named: hsla(210, 50%, 40%, 0.5);
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );
});
