<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Parser\Syntax;
use Tests\Support\ArrayLogger;
use Tests\Support\MemoryLoader;

describe('Sass Color Module Feature', function () {
    beforeEach(function () {
        $this->logger   = new ArrayLogger();
        $this->compiler = new Compiler(logger: $this->logger);
    });

    describe('color alpha and opacity', function () {
        it('returns alpha values and reports the appropriate deprecations', function () {
            $scss = <<<'SCSS'
            @use "sass:color" as c;
            a {
              module-alpha: c.alpha(#e1d7d2);
              module-opacity: c.opacity(rgb(210 225 221 / 0.4));
              global-alpha: alpha(rgb(210 225 221 / 0.4));
              global-opacity: opacity(#e1d7d2);
              modern-module-opacity: c.opacity(oklch(50% 0.2 150 / 0.6));
              modern-global-opacity: opacity(oklch(50% 0.2 150 / 0.6));
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            a {
              module-alpha: 1;
              module-opacity: 0.4;
              global-alpha: 0.4;
              global-opacity: 1;
              modern-module-opacity: 0.6;
              modern-global-opacity: 0.6;
            }
            CSS;

            expect($this->compiler->compileString($scss))->toEqualCss($expected);

            $messages   = array_column($this->logger->records, 'message');
            $suggestion = '. Suggestion: color.channel($color, "alpha")';

            expect(array_column($this->logger->records, 'level'))->toBe(
                array_fill(0, 6, 'warning'),
            )
                ->and($messages[0])->toBe(
                    'input.scss:3 >>> [color-opacity] color.alpha() is deprecated' . $suggestion,
                )
                ->and($messages[1])->toBe(
                    'input.scss:4 >>> [color-opacity] color.opacity() is deprecated' . $suggestion,
                )
                ->and($messages[2])->toBe(
                    'input.scss:5 >>> [color-opacity] alpha() is deprecated' . $suggestion,
                )
                ->and($messages[3])->toStartWith('input.scss:6 >>> [global-builtin] ')
                ->and($messages[3])->toContain('Use color.opacity instead.')
                ->and($messages[4])->toBe(
                    'input.scss:7 >>> [color-opacity] color.opacity() is deprecated' . $suggestion,
                )
                ->and($messages[5])->toStartWith('input.scss:8 >>> [global-builtin] ');
        });

        it('keeps CSS filters and warns only for the module calls', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            @use "sass:string";
            @use "sass:meta";
            a {
              global-alpha: alpha(opacity=40, style=1);
              global-opacity: opacity($color: 25%);
              variable: opacity(var(--opacity));
              calculated: opacity(calc(1em + 1%));
              module-alpha: color.alpha($color: string.unquote("opacity=40"));
              module-opacity: color.opacity($color: 25%);
              calculated-string: opacity(string.unquote("calc(1)"));
              indirect-opacity: meta.call(meta.get-function("opacity", $module: "color"), $color: 25%);
              named-global-alpha: alpha($color: string.unquote("opacity=40"));
              unicode-string: opacity(string.unquote("var(é)"));
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            @charset "UTF-8";
            a {
              global-alpha: alpha(opacity=40, style=1);
              global-opacity: opacity(25%);
              variable: opacity(var(--opacity));
              calculated: opacity(calc(1em + 1%));
              module-alpha: alpha(opacity=40);
              module-opacity: opacity(25%);
              calculated-string: opacity(calc(1));
              indirect-opacity: opacity(25%);
              named-global-alpha: alpha(opacity=40);
              unicode-string: opacity(var(é));
            }
            CSS;

            expect($this->compiler->compileString($scss))->toEqualCss($expected);

            $messages = array_column($this->logger->records, 'message');

            expect(array_column($this->logger->records, 'level'))->toBe(
                ['warning', 'warning', 'warning'],
            )
                ->and($messages[0])->toStartWith('input.scss:9 >>> [color-module-compat] ')
                ->and($messages[0])->toContain('Recommendation: alpha(opacity=40)')
                ->and($messages[1])->toStartWith('input.scss:10 >>> [color-module-compat] ')
                ->and($messages[1])->toContain('Recommendation: opacity(25%)')
                ->and($messages[2])->toStartWith('input.scss:12 >>> [color-module-compat] ')
                ->and($messages[2])->toContain('Recommendation: opacity(25%)');
        });

        it('preserves alpha and opacity filters in standalone and loaded CSS', function () {
            $source = <<<'CSS'
            .a {
              width: calc(alpha(.1) + (1px + 2px));
              filter: alpha(.10) opacity(theme()) opacity(calc(0.1 + 0.2)) grayscale(.5);
            }
            CSS;

            $expected = /** @lang text */ <<<'CSS'
            .a {
              width: calc(alpha(0.1) + 3px);
              filter: alpha(0.1) opacity(theme()) opacity(0.3) grayscale(0.5);
            }
            CSS;

            $compiler = new Compiler(
                loader: new MemoryLoader(['plain.css' => $source]),
                logger: $this->logger,
            );

            expect($compiler->compileString($source, Syntax::CSS))->toEqualCss($expected)
                ->and($compiler->compileString('@use "plain";'))->toEqualCss($expected)
                ->and($this->logger->records)->toBeEmpty();
        });

        it(
            'rejects named arguments after a proprietary alpha filter',
            function (string $call, array $warnings) {
                $scss = "@use 'sass:color'; a { value: $call; }";

                expect(fn() => $this->compiler->compileString($scss))->toThrow(
                    SassArgumentException::class,
                    'No parameter named $extra.',
                )->and(array_column($this->logger->records, 'message'))->toBe($warnings);
            },
        )->with([
            ['alpha(opacity=40, $extra: 1)', []],
            ['color.alpha(opacity=40, $extra: 1)', [
                'input.scss:1 >>> [color-module-compat] Using color.alpha() for a Microsoft filter '
                . 'is deprecated. Recommendation: alpha(opacity=40)',
            ]],
        ]);

        it('rejects modern colors in alpha before warning', function (string $function) {
            $scss = "@use 'sass:color'; a { value: $function(oklch(50% 0.2 150 / 0.6)); }";

            expect(fn() => $this->compiler->compileString($scss))->toThrow(
                SassArgumentException::class,
                "$function() is only supported for legacy colors. Please use color.channel() instead.",
            )->and($this->logger->records)->toBeEmpty();
        })->with(['alpha', 'color.alpha']);

        it(
            'reports deprecation before rejecting an invalid color',
            function (string $call, string $id) {
                $scss = "@use 'sass:color'; @use 'sass:string'; a { value: $call; }";

                expect(fn() => $this->compiler->compileString($scss))->toThrow(
                    SassArgumentException::class,
                )
                    ->and(array_column($this->logger->records, 'level'))->toBe(['warning'])
                    ->and($this->logger->records[0]['message'])->toStartWith(
                        "input.scss:1 >>> [$id] ",
                    );
            },
        )->with([
            ['alpha(2)', 'color-opacity'],
            ['color.alpha(2)', 'color-opacity'],
            ['opacity(foo)', 'global-builtin'],
            ['opacity(theme())', 'global-builtin'],
            ['opacity("calc(1)")', 'global-builtin'],
            ['opacity(var())', 'global-builtin'],
            ['opacity(string.unquote("calc("))', 'global-builtin'],
            ['opacity(string.unquote("var(é"))', 'global-builtin'],
            ['color.opacity(var(--opacity))', 'color-opacity'],
        ]);

        it(
            'rejects invalid alpha and opacity arity before warning',
            function (string $call, string $error) {
                $scss = "@use 'sass:color'; a { value: $call; }";

                expect(fn() => $this->compiler->compileString($scss))->toThrow(
                    SassArgumentException::class,
                    $error,
                )
                    ->and($this->logger->records)->toBeEmpty();
            },
        )->with([
            ['alpha()', 'Missing argument $color.'],
            ['alpha(red, blue)', 'Only 1 argument allowed, but 2 were passed.'],
            ['opacity(0.4, 0.5)', 'Only 1 argument allowed, but 2 were passed.'],
            ['color.opacity(0.4, 0.5)', 'Only 1 argument allowed, but 2 were passed.'],
            [
                'opacity(0.4, $color: 0.5)',
                'Argument $color was passed both by position and by name.',
            ],
        ]);
    });

    describe('color.grayscale()', function () {
        it('converts red to grey via oklch', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-grayscale { value: color.grayscale(#ff0000); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-grayscale {
              value: rgb(50%, 50%, 50%);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('grayscales oklch() by zeroing chroma', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.grayscale(oklch(50% 80% 270deg)); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .a {
              color: oklch(50% 0 270deg);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('grayscales color(srgb) by converting through oklch', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.grayscale(color(srgb 0.4 0.2 0.6)); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            expect($css)->toContain('color(srgb');
        });
    });

    describe('color.complement()', function () {
        it('returns cyan for red', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-complement { value: color.complement(#ff0000); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-complement {
              value: aqua;
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('computes complement of oklch() natively', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.complement(oklch(50% 0.12 70deg), oklch); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .a {
              color: oklch(50% 0.12 250deg);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('computes complement of legacy color in oklch space', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.complement(#6b717f, oklch); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            expect($css)->toContain('rgb(');
        });
    });

    describe('color.change()', function () {
        it('changes red channel of hex color', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-change { value: color.change(#112233, $red: 255); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-change {
              value: #ff2233;
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('changes color(srgb) channels in 0-1 range', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.change(color(srgb 0 0.2 0.4), $red: 0.8, $blue: 0.1); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .a {
              color: color(srgb 0.8 0.2 0.1);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('changes legacy hex color in oklch space', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.change(#998099, $lightness: 30%, $space: oklch); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            expect($css)->toContain('rgb(');
        });
    });

    describe('color.adjust()', function () {
        it('adjusts blue channel of hex color', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-adjust { value: color.adjust(#112233, $blue: 10); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-adjust {
              value: #11223d;
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('adjusts lab() channels natively', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.adjust(lab(40% 30 40), $lightness: 10%, $a: -20); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .a {
              color: lab(50% 10 40);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('adjusts legacy hex color in oklch space', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .a { color: color.adjust(#d2e1dd, $hue: 45deg, $space: oklch); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            expect($css)->toContain('rgb(');
        });
    });

    describe('color.scale()', function () {
        it('compiles color.scale()', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-scale { value: color.scale(#000000, $red: 50%); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-scale {
              value: rgb(50%, 0%, 0%);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it('compiles color.scale() with float rgb channels', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-scale { value: color.scale(#6b717f, $red: 15%); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-scale {
              value: rgb(50.6666666667%, 44.3137254902%, 49.8039215686%);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });

        it(
            'compiles color.scale() in oklch space and preserves native oklch output',
            function () {
                $scss = <<<'SCSS'
                @use "sass:color";
                .color-scale { value: color.scale(oklch(80% 20% 120deg), $chroma: 50%, $alpha: -40%); }
                SCSS;

                $css = $this->compiler->compileString($scss);

                $expected = /** @lang text */ <<<'CSS'
                .color-scale {
                  value: oklch(80% 0.24 120deg / 0.6);
                }
                CSS;

                expect($css)->toEqualCss($expected);
            },
        );
    });

    describe('color.invert()', function () {
        it('compiles color.invert() in display-p3 space', function () {
            $scss = <<<'SCSS'
            @use "sass:color";
            .color-invert { value: color.invert(#550e0c, 20%, $space: display-p3); }
            SCSS;

            $css = $this->compiler->compileString($scss);

            $expected = /** @lang text */ <<<'CSS'
            .color-invert {
              value: rgb(40.5857918438%, 24.0674867532%, 23.306133858%);
            }
            CSS;

            expect($css)->toEqualCss($expected);
        });
    });
});
