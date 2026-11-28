<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;

describe('Color modification validation', function () {
    it('preserves grayscale as a css filter for an unquoted calculation', function () {
        $source = <<<'SCSS'
        @use "sass:string";
        a { filter: grayscale(string.unquote('calc(1)')); }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        a {
          filter: grayscale(calc(1));
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('requires a real color value', function (string $mode, string $color) {
        $amount = $mode === 'scale' ? '50%' : '.5';
        $source = '@use "sass:color"; @use "sass:meta"; a { value: color.' . $mode . '(' . $color . ', $alpha: ' . $amount . '); }';

        expect(fn() => (new Compiler())->compileString($source))->toThrow(
            SassArgumentException::class,
        );
    })->with(['adjust', 'change', 'scale'])->with([
        '1', 'null', 'none', '"red"', 'unquote("red")', 'var(--color)', 'currentColor', '(red, blue)', '(a: b)', 'true',
        'rgb(var(--r) 0 0)', 'meta.call(meta.get-function("rgb", $css: true), 1, 2, 3)',
    ]);

    it(
        'rejects extra positional arguments and recovers on the next compilation',
        function (string $mode) {
            $compiler = new Compiler();

            expect(
                fn() => $compiler->compileString(
                    '@use "sass:color"; a { value: color.' . $mode . '(#369, 1); }',
                ),
            )
                ->toThrow(
                    InvalidColorChannelsException::class,
                    'Only one positional argument is allowed.',
                );

            $expected = /** @lang text */ <<<'CSS'
            a {
              value: 0.5;
            }
            CSS;

            expect(
                $compiler->compileString(
                    '@use "sass:color"; a { value: color.channel(color.change(#369, $alpha: .5), "alpha"); }',
                ),
            )
                ->toEqualCss($expected);
        },
    )->with(['adjust', 'change', 'scale']);

    it(
        'rejects legacy parameter aliases as unknown modifier channels',
        function (string $mode, string $channel) {
            $source = '@use "sass:color"; a { value: color.' . $mode . '(#369, $' . $channel . ': 10); }';

            expect(fn() => (new Compiler())->compileString($source))
                ->toThrow(
                    UnknownColorChannelException::class,
                    "Unknown rgb channel '$channel'.",
                );
        },
    )->with(['adjust', 'change', 'scale'])->with(['amount', 'degrees', 'channel']);

    it('rejects invalid scale inputs', function (string $argument) {
        expect(
            fn() => (new Compiler())->compileString(
                '@use "sass:color"; a { value: color.scale(#369, ' . $argument . '); }',
            ),
        )
            ->toThrow(SassArgumentException::class);
    })->with([
        '$red: 50', '$red: 10px', '$red: 101%', '$alpha: -101%', '$red: none', '$alpha: null', '$hue: 10%',
        '$red: calc(NaN * 1%)', '$alpha: calc(infinity * 1%)', '$alpha: calc(-infinity * 1%)',
    ]);

    it(
        'rejects invalid change alpha instead of silently clamping it',
        function (string $value) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a { value: color.change(#369, $alpha: ' . $value . '); }',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class, '$alpha: Expected');
        },
    )->with(['-.001', '1.001', '150%', 'calc(NaN)', 'calc(infinity)', 'calc(-infinity)']);

    it(
        'keeps quoted none and quoted spaces distinct from keywords',
        function (string $mode, string $argument) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a { value: color.' . $mode . '(#369, ' . $argument . '); }',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['adjust', 'change', 'scale'])->with(
        ['$red: "none"', '$alpha: "none"', '$space: "rgb"'],
    );

    it('validates units in modern and hwb channels', function (string $expression) {
        expect(
            fn() => (new Compiler())->compileString(
                '@use "sass:color"; a { value: ' . $expression . '; }',
            ),
        )
            ->toThrow(InvalidColorChannelsException::class);
    })->with([
        'color.adjust(#369, $red: 1px)',
        'color.change(lab(50% 10 20), $a: 1deg)',
        'color.adjust(oklch(.5 .1 30), $hue: 10%)',
        'color.change(hwb(210 20% 40%), $whiteness: 20)',
    ]);

    it('retains accepted legacy unit behavior and explicit missing alpha', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $hsl: color.adjust(hsl(210 50% 40%), $hue: 60px, $lightness: 10px);
        $hwb: color.change(hwb(210 20% 40%), $hue: 60%);
        $alpha: color.change(#369, $alpha: .5px);
        $missing: color.change(color(display-p3 .2 .4 .6), $alpha: none);
        .result {
          hue: color.channel($hsl, "hue");
          lightness: color.channel($hsl, "lightness");
          hwb-hue: color.channel($hwb, "hue");
          alpha: color.channel($alpha, "alpha");
          missing-alpha: color.is-missing($missing, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          hue: 270deg;
          lightness: 50%;
          hwb-hue: 60deg;
          alpha: 0.5;
          missing-alpha: true;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('normalizes non-finite results after adjustment and accepts fuzzy bounds', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $rgb: color.adjust(#369, $red: calc(NaN));
        $hsl: color.adjust(hsl(210 50% 40%), $hue: calc(infinity));
        $lch: color.adjust(lch(50% 20 30deg), $hue: calc(infinity));
        $alpha: color.change(#369, $alpha: 100.000000000001%);
        .result {
          red: color.channel($rgb, "red");
          hsl-hue: color.channel($hsl, "hue");
          lch-hue: color.channel($lch, "hue");
          alpha: color.channel($alpha, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          red: 0;
          hsl-hue: 0deg;
          lch-hue: 0deg;
          alpha: 1;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
