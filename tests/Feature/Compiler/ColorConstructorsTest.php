<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;

describe('Compiler', function () {
    beforeEach(function () {
        $this->compiler = new Compiler();
    });

    it('compiles all Sass color spaces without problems', function () {
        $source = <<<'SCSS'
        .all-spaces {
          --rgb:              rgb(12 34 56);
          --hwb:              hwb(210deg 20% 30%);
          --hsl:              hsl(210deg 40% 50%);
          --srgb:             color(srgb 0.1 0.2 0.3);
          --srgb-linear:      color(srgb-linear 0.1 0.2 0.3);
          --display-p3:       color(display-p3 0.1 0.2 0.3);
          --display-p3-linear:color(display-p3-linear 0.1 0.2 0.3);
          --a98-rgb:          color(a98-rgb 0.1 0.2 0.3);
          --prophoto-rgb:     color(prophoto-rgb 0.1 0.2 0.3);
          --rec2020:          color(rec2020 0.1 0.2 0.3);
          --xyz:              color(xyz 0.1 0.2 0.3);
          --xyz-d50:          color(xyz-d50 0.1 0.2 0.3);
          --xyz-d65:          color(xyz-d65 0.1 0.2 0.3);
          --lab:              lab(60% 10 20);
          --lch:              lch(60% 30 200deg);
          --oklab:            oklab(50% 0.1 0.2);
          --oklch:            oklch(50% 0.1 200deg);

          background-color: var(--rgb);
          border: 8px solid var(--hwb);
          color: var(--hsl);
          outline: 4px solid var(--srgb);
          box-shadow: 0 10px 30px var(--srgb-linear);
          text-decoration-color: var(--display-p3);
          accent-color: var(--a98-rgb);
          caret-color: var(--display-p3-linear);
          column-rule-color: var(--prophoto-rgb);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .all-spaces {
          --rgb: rgb(12 34 56);
          --hwb: hwb(210deg 20% 30%);
          --hsl: hsl(210deg 40% 50%);
          --srgb: color(srgb 0.1 0.2 0.3);
          --srgb-linear: color(srgb-linear 0.1 0.2 0.3);
          --display-p3: color(display-p3 0.1 0.2 0.3);
          --display-p3-linear:color(display-p3-linear 0.1 0.2 0.3);
          --a98-rgb: color(a98-rgb 0.1 0.2 0.3);
          --prophoto-rgb: color(prophoto-rgb 0.1 0.2 0.3);
          --rec2020: color(rec2020 0.1 0.2 0.3);
          --xyz: color(xyz 0.1 0.2 0.3);
          --xyz-d50: color(xyz-d50 0.1 0.2 0.3);
          --xyz-d65: color(xyz-d65 0.1 0.2 0.3);
          --lab: lab(60% 10 20);
          --lch: lch(60% 30 200deg);
          --oklab: oklab(50% 0.1 0.2);
          --oklch: oklch(50% 0.1 200deg);
          background-color: var(--rgb);
          border: 8px solid var(--hwb);
          color: var(--hsl);
          outline: 4px solid var(--srgb);
          box-shadow: 0 10px 30px var(--srgb-linear);
          text-decoration-color: var(--display-p3);
          accent-color: var(--a98-rgb);
          caret-color: var(--display-p3-linear);
          column-rule-color: var(--prophoto-rgb);
        }
        CSS;

        expect($this->compiler->compileString($source))->toEqualCss($expected);
    });

    it('rejects empty rgb component list', function () {
        $scss = /** @lang text */ 'a { x: rgb(()); }';

        expect(fn() => $this->compiler->compileString($scss))
            ->toThrow(SassArgumentException::class, 'Color component list may not be empty.');
    });

    it('rejects comma-separated rgb component list', function () {
        $scss = /** @lang text */ 'a { x: rgb((255, 0, 0)); }';

        expect(fn() => $this->compiler->compileString($scss))
            ->toThrow(
                SassArgumentException::class,
                'Expected a space- or slash-separated list, was (255, 0, 0)',
            );
    });

    it('rejects non-number rgb channel value', function () {
        $scss = /** @lang text */ 'a { x: rgb(red 0 0); }';

        expect(fn() => $this->compiler->compileString($scss))
            ->toThrow(
                SassArgumentException::class,
                'Expected red channel to be a number, was red.',
            );
    });

    it('accepts slash inside the last hsl component', function () {
        $scss = <<<'SCSS'
        a { x: hsl(30deg 50% 50%/0.5); }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        a {
          x: hsla(30, 50%, 50%, 0.5);
        }
        CSS;

        $css = $this->compiler->compileString($scss);

        expect($css)->toEqualCss($expected);
    });

    it('computes rgba alpha expressions inside plain CSS functions', function () {
        $source = <<<'SCSS'
        $black: #000;
        $opacity: .2;
        $function: unknownfn;

        .wave {
          mask-image: linear-gradient(130deg, $black 55%, rgba(0, 0, 0, (1 - $opacity)) 75%, $black 95%);
        }

        .other {
          background: unknownfn(rgba(0, 0, 0, (1 - $opacity)));
        }

        .interpolated {
          background: #{$function}(rgba(0, 0, 0, (1 - $opacity)));
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .wave {
          mask-image: linear-gradient(130deg, #000 55%, rgba(0, 0, 0, 0.8) 75%, #000 95%);
        }

        .other {
          background: unknownfn(rgba(0, 0, 0, 0.8));
        }

        .interpolated {
          background: unknownfn(rgba(0, 0, 0, 0.8));
        }
        CSS;

        expect($this->compiler->compileString($source))->toEqualCss($expected);
    });

    it(
        'propagates undefined variables in rgba alpha expressions inside CSS functions',
        function () {
            $source = /** @lang text */ 'a { x: unknownfn(rgba(0, 0, 0, ($missing))); }';

            expect(fn() => $this->compiler->compileString($source))
                ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $missing');
        },
    );

    it('evaluates a Sass alpha helper once inside nested CSS functions', function () {
        $source = <<<'SCSS'
        $calls: 0;

        @function opacity() {
          $calls: $calls + 1 !global;
          @return .2;
        }

        .nested {
          background: outer(inner(rgba(0, 0, 0, (1 - opacity()))));
          calls: $calls;
        }
        SCSS;

        expect($this->compiler->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .nested {
          background: outer(inner(rgba(0, 0, 0, 0.8)));
          calls: 1;
        }
        CSS);
    });
});
