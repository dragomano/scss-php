<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Modern color constructor validation', function () {
    it('rejects invalid units and quoted missing components', function (string $expression) {
        expect(fn() => (new Compiler())->compileString('a { value: ' . $expression . '; }'))
            ->toThrow(SassArgumentException::class);
    })->with([
        'lab(50% 1px 20)', 'lch(50% 1deg 30)', 'lch(50% 10 30%)', 'oklab(50% .1 1turn)',
        'oklch(.5 .1 30px)', 'color(srgb 1deg .2 .3)', 'color(xyz .1 .2 10px)',
        'lab(50% 10 20 / 1px)', 'oklch(.5 .1 30 / 50deg)', 'color(srgb .1 .2 .3 / 1turn)',
        'lab("none" 10 20)', 'lch(50% "none" 30)', 'oklab(.5 .1 "none")',
        'oklch(.5 .1 30 / "none")', 'color("srgb" .1 .2 .3)', 'color(srgb .1 "none" .3)',
        'lab(50% true 20)', 'color(null .1 .2 .3)', 'lab(50% 10 20 / null)',
    ]);

    it('requires exactly three channels in an unbracketed list', function (string $expression) {
        expect(fn() => (new Compiler())->compileString('a { value: ' . $expression . '; }'))
            ->toThrow(SassArgumentException::class);
    })->with([
        'lab()', 'lab(50% 10)', 'lab(50% 10 20 30)', 'lab(50% 10 20 / .5 30)',
        'lab(50%, 10, 20)', 'lab([50% 10 20])', 'lab((50%, 10, 20))', 'lab(())',
        'lab([50% 10 20] / .5)', 'lab(50% 10 20 /)',
        'color(srgb .1 .2)', 'color(srgb .1 .2 .3 .4)', 'color(srgb, .1, .2, .3)',
        'color([srgb .1 .2 .3])', 'color(())',
    ]);

    it(
        'does not remap unrelated named parameters into constructor arguments',
        function (string $name, string $parameter) {
            $input = $name === 'color' ? 'srgb .1 .2 .3' : '50% 10 20';

            expect(
                fn() => (new Compiler())->compileString(
                    'a { value: ' . $name . '($' . $parameter . ': ' . $input . '); }',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch', 'color'])->with(
        ['color', 'amount', 'degrees', 'channel', 'bogus'],
    );

    it('rejects duplicate and unknown parameters', function (string $arguments) {
        expect(fn() => (new Compiler())->compileString('a { value: lab(' . $arguments . '); }'))
            ->toThrow(SassArgumentException::class);
    })->with([
        '50% 10 20, $channels: 60% 20 30',
        '50% 10 20, $bogus: 1',
        '$channels: 50% 10 20, $alpha: .5',
    ], );

    it('binds named channels and description while preserving native fields', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        a {
          lab: color.channel(lab($channels: 50% 20% -40% / 50%), "a");
          lch: color.channel(lch($channels: 50% 10 .5turn), "hue");
          oklab: color.channel(oklab($channels: .5 25% -25%), "b");
          oklch: color.channel(oklch($channels: 50% 25% 500grad), "chroma");
          xyz: color.channel(color($description: XYZ-D65 120% -10% none / none), "x");
          missing: color.is-missing(color($description: srgb .1 .2 .3 / none), "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        a {
          lab: 25;
          lch: 180deg;
          oklab: -0.1;
          oklch: 0.1;
          xyz: 1.2;
          missing: true;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('evaluates earlier numeric divisions before the final alpha separator', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        a {
          lab: color.channel(lab(50% 10 20 / .5 / .2), "b");
          lch: color.channel(lch(50% 10 20deg / .5 / .2), "hue");
          oklab: color.channel(oklab(.5 .1 .2 / .5 / .2), "b");
          oklch: color.channel(oklch(.5 .1 20deg / .5 / 2 / .2), "hue");
          color: color.channel(color(srgb .1 .2 .3 / .5 / .2), "blue");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        a {
          lab: 40;
          lch: 40deg;
          oklab: 0.4;
          oklch: 20deg;
          color: 0.6;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('preserves unresolved and relative expressions as CSS', function (string $expression) {
        $expected = /** @lang text */ <<<CSS
        a {
          value: $expression;
        }
        CSS;

        expect((new Compiler())->compileString('a { value: ' . $expression . '; }'))
            ->toEqualCss($expected);
    })->with([
        'lab(var(--channels))', 'lch(from red l c h)', 'oklab(var(--l) 0 0)',
        'oklch(50% 0.1 20deg/var(--alpha))', 'color(var(--space) 0.1 0.2 0.3)',
    ]);

    it(
        'evaluates calculated alpha separately from the last channel',
        function (string $name, string $channels, string $alpha, string $expectedAlpha) {
            $expression = $name . '(' . $channels . ' / calc(' . $alpha . ' * 1%))';
            $source = '@use "sass:color"; a { value: color.channel(' . $expression . ', "alpha"); }';
            $expected = /** @lang text */ <<<CSS
            a {
              value: $expectedAlpha;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        ['lab', '50% 10 20'], ['lch', '50% 10 20deg'], ['oklab', '.5 .1 .2'],
        ['oklch', '.5 .1 20deg'], ['color', 'srgb .1 .2 .3'],
    ])->with([['NaN', '0'], ['infinity', '1'], ['-infinity', '0'], ['50', '0.5']]);

    it('normalizes constructor negative zero without clamping raw channels', function () {
        $expected = /** @lang text */ <<<'CSS'
        a {
          value: color(srgb 0 0 0);
        }
        CSS;

        expect(
            (new Compiler())->compileString('a { value: color(srgb calc(-0) 0 0); }'),
        )->toEqualCss(
            $expected,
        );
    });

    it('restores the compilation context after constructor errors', function () {
        $compiler = new Compiler();
        $expected = /** @lang text */ <<<'CSS'
        a {
          value: lab(50% 10 20);
        }
        CSS;

        expect(fn() => $compiler->compileString('a { value: lab(50% 1px 20); }'))->toThrow(
            SassArgumentException::class,
        )
            ->and($compiler->compileString('a { value: lab($channels: 50% 10 20); }'))
            ->toEqualCss($expected);
    });
});
