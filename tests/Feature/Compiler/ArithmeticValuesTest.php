<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\UndefinedOperationException;
use Bugo\SCSS\Parser\Syntax;
use Tests\Support\ArrayLogger;

describe('Compiler', function () {
    beforeEach(function () {
        $this->logger   = new ArrayLogger();
        $this->compiler = new Compiler(logger: $this->logger);
    });

    describe('compileString()', function () {
        it('keeps modulo and remainder as numeric values at infinite operands', function () {
            $source = <<<'SCSS'
            @use "sass:meta";
            .test {
              positive-modulo: calc(infinity) % calc(infinity);
              negative-modulo: calc(-infinity) % calc(-infinity);
              opposite-modulo: -5 % calc(infinity);
              numeric-type: meta.type-of(-5 % calc(infinity));
              positive-mod: mod(5, calc(infinity));
              negative-mod: mod(-5, calc(-infinity));
              infinite-rem: rem(calc(infinity), calc(-infinity));
              negative-infinite-rem: rem(calc(-infinity), calc(infinity));
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              positive-modulo: calc(NaN);
              negative-modulo: calc(NaN);
              opposite-modulo: calc(NaN);
              numeric-type: number;
              positive-mod: 5;
              negative-mod: -5;
              infinite-rem: calc(infinity);
              negative-infinite-rem: calc(-infinity);
            }
            CSS;

            expect($this->compiler->compileString($source))->toEqualCss($expected);
        });

        it('preserves remainder zero signs and compares infinities numerically', function () {
            $source = <<<'SCSS'
            @use "sass:math";
            .test {
              positive-zero-negative: math.div(1, rem(0, -3));
              negative-zero-positive: math.div(1, rem(-0.0, 3));
              negative-zero-negative: math.div(1, rem(-0.0, -3));
              exact-positive-negative: math.div(1, rem(6, -3));
              exact-negative-positive: math.div(1, rem(-6, 3));
              exact-negative-negative: math.div(1, rem(-6, -3));
              infinity-equal: calc(infinity) == calc(infinity);
              negative-infinity-equal: calc(-infinity) == calc(-infinity);
              converted-infinity-equal: calc(infinity * 1in) == calc(infinity * 1px);
              nan-equal: calc(NaN) == calc(NaN);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              positive-zero-negative: calc(-infinity);
              negative-zero-positive: calc(-infinity);
              negative-zero-negative: calc(infinity);
              exact-positive-negative: calc(-infinity);
              exact-negative-positive: calc(-infinity);
              exact-negative-negative: calc(infinity);
              infinity-equal: true;
              negative-infinity-equal: true;
              converted-infinity-equal: true;
              nan-equal: false;
            }
            CSS;

            expect($this->compiler->compileString($source))->toEqualCss($expected);
        });

        it('formats scientific notation numbers in declarations', function () {
            $scss = <<<'SASS'
            .test {
              wide: 5.2e3;
              tiny: 6e-2;
            }
            SASS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              wide: 5200;
              tiny: 0.06;
            }
            CSS;

            $css = $this->compiler->compileString($scss, Syntax::SASS);

            expect($css)->toEqualCss($expected);
        });

        it('keeps calc wrapper for compound units in declarations', function () {
            $scss = <<<'SASS'
            @use 'sass:math';

            $degrees-per-second: math.div(20deg, 1s);

            .test {
              area: 4px * 6px;
              velocity: math.div(5px, 2s);
              complex: 5px * math.div(math.div(30deg, 2s), 24em);
              ratio: $degrees-per-second;
              inverse: math.div(1, $degrees-per-second);
            }
            SASS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              area: calc(24px * 1px);
              velocity: calc(2.5px / 1s);
              complex: calc(3.125px * 1deg / 1s / 1em);
              ratio: calc(20deg / 1s);
              inverse: calc(0.05s / 1deg);
            }
            CSS;

            $css = $this->compiler->compileString($scss, Syntax::SASS);

            expect($css)->toEqualCss($expected);
        });

        it('throws for incompatible units in arithmetic expressions', function () {
            $scss = <<<'SASS'
            .test {
              bad: 1in + 1s;
            }
            SASS;

            expect(fn() => $this->compiler->compileString($scss, Syntax::SASS))
                ->toThrow(
                    IncompatibleUnitsException::class,
                    '1in and 1s have incompatible units.',
                );
        });

        it('throws for sassscript arithmetic with calculation values', function () {
            $scss = <<<'SASS'
            $width: calc(100% + 10px);

            .test {
              bad: $width * 2;
            }
            SASS;

            expect(fn() => $this->compiler->compileString($scss, Syntax::SASS))
                ->toThrow(
                    UndefinedOperationException::class,
                    'Undefined operation "calc(100% + 10px) * 2".',
                );
        });

        it('evaluates modulo inside legacy max() function calls', function () {
            $scss = <<<'SCSS'
            $padding: 12px;
            .post {
              padding-left: max($padding, env(safe-area-inset-left));
              padding-right: max($padding, env(safe-area-inset-right));
            }
            .sidebar {
              padding-left: max($padding % 10, 20px);
              padding-right: max($padding % 10, 20px);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .post {
              padding-left: max(12px, env(safe-area-inset-left));
              padding-right: max(12px, env(safe-area-inset-right));
            }

            .sidebar {
              padding-left: 20px;
              padding-right: 20px;
            }
            CSS;

            $css = $this->compiler->compileString($scss);

            expect($css)->toEqualCss($expected);
        });

        it('evaluates modulo inside legacy min abs and round function calls', function () {
            $scss = <<<'SCSS'
            $padding: 12px;
            .test {
              min-value: min($padding % 10, 5px);
              abs-value: abs(-$padding % 10);
              round-value: round($padding % 10);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              min-value: 2px;
              abs-value: 8px;
              round-value: 2px;
            }
            CSS;

            $css = $this->compiler->compileString($scss);

            expect($css)->toEqualCss($expected);
        });

        it(
            'evaluates arithmetic segment after identifier token in declaration values',
            function () {
                $scss = <<<'SASS'
                @use 'sass:math';

                $transition-speed: math.div(1s, 50px);

                .slider {
                  transition: left (120px - 10px) * $transition-speed;
                }
                SASS;

                $expected = /** @lang text */ <<<'CSS'
                .slider {
                  transition: left 2.2s;
                }
                CSS;

                $css = $this->compiler->compileString($scss, Syntax::SASS);

                expect($css)->toEqualCss($expected);
            },
        );

        it('builds calc from a concatenation chain with a spaced unquote result', function () {
            $source = <<<'SCSS'
            @use 'sass:math';
            @use 'sass:meta';
            @use 'sass:string';

            @function add($first, $second, $return-calc: true) {
              @if meta.type-of($first) == number and meta.type-of($second) == number and math.compatible($first, $second) {
                @return $first + $second;
              }

              @return if($return-calc, calc(#{$first} + #{$second}), $first + string.unquote(' + ') + $second);
            }

            .form-control {
              height: add(1.5 * 1em, add(0.75rem * 2, 2px, false));
            }
            SCSS;

            expect($this->compiler->compileString($source))->toEqualCss(
                /** @lang text */
                <<<'CSS'
                .form-control {
                  height: calc(1.5em + 1.5rem + 2px);
                }
                CSS,
            );
        });
    });
});
