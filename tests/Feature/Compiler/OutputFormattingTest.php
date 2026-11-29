<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\ArrayLogger;
use Tests\Support\MemoryLoader;

describe('Output Formatting', function () {
    beforeEach(function () {
        $this->logger   = new ArrayLogger();
        $this->compiler = new Compiler(logger: $this->logger);
    });

    it('compiles empty SCSS input to empty string', function () {
        $css = $this->compiler->compileString('');

        expect($css)->toBe('');
    });

    it('shortens 6-char hex literals in compressed style', function () {
        $compiler = new Compiler(new CompilerOptions(
            style: Style::COMPRESSED,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));

        $css = $compiler->compileString('.a { color: #ff0000; background: #003366; }');

        expect($css)->toBe('.a{color:#f00;background:#036}');
    });

    it(
        'shortens 8-char hex literals with alpha in compressed style when all pairs match',
        function () {
            $compiler = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            $css = $compiler->compileString(
                '.a { color: #ff000080; border-color: #aabbccdd; }',
            );

            expect($css)->toBe(
                '.a{color:rgba(255,0,0,.5019607843);border-color:rgba(170,187,204,.8666666667)}',
            );
        },
    );

    it('does not shorten hex literals in expanded style', function () {
        $css = $this->compiler->compileString('.a { color: #ff0000; }');

        $expected = /** @lang text */ <<<'CSS'
        .a {
          color: #ff0000;
        }
        CSS;

        expect($css)->toEqualCss($expected);
    });

    it('does not shorten hex inside strings in compressed style', function () {
        $compiler = new Compiler(new CompilerOptions(
            style: Style::COMPRESSED,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));

        $css = $compiler->compileString('.a { content: "#ff0000"; }');

        expect($css)->toBe('.a{content:"#ff0000"}');
    });

    it(
        'converts functional notation for oklch results to hex in compressed style',
        function () {
            $compiler = new Compiler(new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            $scss = <<<'SCSS'
            @use "sass:color";
            $venus: #998099;
            .color-oklch {
              scale: color.scale($venus, $lightness: +15%, $space: oklch);
              mix: color.mix($venus, midnightblue, $method: oklch);
            }
            SCSS;

            $css = $compiler->compileString($scss);

            expect($css)->toBe('.color-oklch{scale:#aa91aa;mix:#604b85}');
        },
    );

    it('converts fractional rgb functions to hex in compressed style', function () {
        $compiler = new Compiler(new CompilerOptions(
            style: Style::COMPRESSED,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));

        $scss = <<<'SCSS'
        @use "sass:color";
        .a {
          mix: color.mix(#036, #d2e1dd, $method: rgb);
          scale: color.scale(#000, $red: 50%);
          invert: color.invert(#550e0c, 20%, $space: display-p3);
        }
        SCSS;

        $css = $compiler->compileString($scss);

        expect($css)->toBe('.a{mix:#698aa2;scale:#800000;invert:#673d3b}');
    });

    it('passes through css relative color functions', function () {
        $scss = <<<'SCSS'
        body {
          rgb: rgb(from currentcolor r g b);
          rgba: rgba(from currentcolor r g b / alpha);
          hsl: hsl(from currentcolor h s l);
          hsla: hsla(from currentcolor h s l / alpha);
          hwb: hwb(from currentcolor h w b);
          lab: lab(from currentcolor l a b);
          lch: lch(from currentcolor l c h);
          oklab: oklab(from currentcolor l a b);
          oklch: oklch(from currentcolor l c h);
          color: color(from currentcolor srgb r g b / alpha);
        }
        SCSS;

        $css = $this->compiler->compileString($scss);

        $expected = /** @lang text */ <<<'CSS'
        body {
          rgb: rgb(from currentcolor r g b);
          rgba: rgba(from currentcolor r g b/alpha);
          hsl: hsl(from currentcolor h s l);
          hsla: hsla(from currentcolor h s l/alpha);
          hwb: hwb(from currentcolor h w b);
          lab: lab(from currentcolor l a b);
          lch: lch(from currentcolor l c h);
          oklab: oklab(from currentcolor l a b);
          oklch: oklch(from currentcolor l c h);
          color: color(from currentcolor srgb r g b/alpha);
        }
        CSS;

        expect($css)->toEqualCss($expected);
    });

    it(
        'keeps included declarations, nested rules and extends in source order without empty blocks',
        function (bool $imported) {
            $scss = <<<'SCSS'
            @mixin up($bp) {
              @if $bp == xs {
                @media (min-width: 576px) { @content; }
              } @else {
                @content;
              }
            }

            .a {
              @each $bp in (xs, sm) {
                $infix: if($bp == sm, "", "-sm");

                &#{$infix} {
                  @include up($bp) {
                    flex-flow: row nowrap;

                    %ph-#{$bp} {
                      flex-wrap: nowrap;
                    }

                    > .container {
                      @extend %ph-#{$bp};
                    }

                    @each $size in (sm, md) {
                      > .container-#{$size} {
                        @extend %ph-#{$bp};
                      }
                    }

                    .navbar-nav-scroll {
                      overflow: visible;
                    }
                  }
                }
              }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            @media (min-width: 576px) {
              .a-sm {
                flex-flow: row nowrap;
              }
              .a-sm > .container-md, .a-sm > .container-sm, .a-sm > .container {
                flex-wrap: nowrap;
              }
              .a-sm .navbar-nav-scroll {
                overflow: visible;
              }
            }
            .a {
              flex-flow: row nowrap;
            }
            .a > .container-md, .a > .container-sm, .a > .container {
              flex-wrap: nowrap;
            }
            .a .navbar-nav-scroll {
              overflow: visible;
            }
            CSS;

            $compiler = $imported
                ? new Compiler(
                    loader: new MemoryLoader(['/_layout.scss' => $scss]),
                    logger: $this->logger,
                )
                : $this->compiler;

            expect(
                $compiler->compileString($imported ? '@import "layout";' : $scss),
            )->toEqualCss(
                $expected,
            );
        },
    )->with(['inline' => false, 'imported' => true]);

    it('keeps multi-line selector lists wrapped', function () {
        $scss = <<<'SCSS'
        .a1,
        .a2,
        .a3 {
          color: red;
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .a1,
        .a2,
        .a3 {
          color: red;
        }
        CSS;

        expect($this->compiler->compileString($scss))->toEqualCss($expected);
    });

    it('does not wrap selector lists written on one line', function () {
        $scss = <<<'SCSS'
        .a, .b {
          color: red;
        }

        .c {
          @extend .b;
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .a, .b, .c {
          color: red;
        }
        CSS;

        expect($this->compiler->compileString($scss))->toEqualCss($expected);
    });

    it('keeps extended selectors of a wrapped list wrapped', function () {
        $scss = <<<'SCSS'
        .a,
        .b {
          color: red;
        }

        .c {
          @extend .b;
        }

        .d {
          @extend .b;
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .a,
        .b,
        .d,
        .c {
          color: red;
        }
        CSS;

        expect($this->compiler->compileString($scss))->toEqualCss($expected);
    });

    it(
        'keeps wrapped lists wrapped when the parent selector is resolved inside a mixin',
        function () {
            $scss = <<<'SCSS'
            @mixin hover-focus() {
              &:hover,
              &:focus {
                @content;
              }
            }

            @mixin bg-variant($parent) {
              a#{$parent},
              button#{$parent} {
                @include hover-focus() {
                  background-color: blue;
                }
              }
            }

            @include bg-variant(".bg-primary");
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            a.bg-primary:hover, a.bg-primary:focus,
            button.bg-primary:hover,
            button.bg-primary:focus {
              background-color: blue;
            }
            CSS;

            expect($this->compiler->compileString($scss))->toEqualCss($expected);
        },
    );

    it(
        'keeps wrapped selectors when extensions are collected across stylesheet boundaries',
        function (string $entry, string $extension, string $extendedSelectors) {
            $stylesheet = <<<'SCSS'
            .a,
            .b {
              color: red;
            }
            SCSS;

            $compiler = new Compiler(
                loader: new MemoryLoader(['/_parts.scss' => $stylesheet . "\n" . $extension]),
            );

            expect($compiler->compileString($entry))->toEqualCss(/** @lang text */ <<<CSS
            .a,
            .b,
            $extendedSelectors {
              color: red;
            }
            CSS);
        },
    )->with([
        'inside an import' => [
            '@import "parts";',
            '.c { @extend .b; } .d { @extend .b; }',
            ".d,\n.c",
        ],
        'across modules'   => [
            '@use "parts"; .c { @extend .b; } .d { @extend .b; }',
            '',
            ".c,\n.d",
        ],
    ]);

    it('keeps line breaks local to each rule when selectors repeat', function () {
        $scss = <<<'SCSS'
        .a, .b { color: red; }
        .a,
        .b { color: blue; }
        .c { @extend .b; }
        .d { @extend .b; }
        SCSS;

        expect($this->compiler->compileString($scss))->toEqualCss(/** @lang text */ <<<'CSS'
        .a, .b, .d, .c {
          color: red;
        }

        .a,
        .b,
        .d,
        .c {
          color: blue;
        }
        CSS);
    });

    it(
        'keeps chained placeholder extenders wrapped in source order',
        function (bool $imported, Style $style) {
            $containers = <<<'SCSS'
            .container,
            .container-fluid { width: 100%; }
            @each $size in (sm, md, lg, xl) {
              .container-#{$size} { @extend .container-fluid; }
            }
            SCSS;

            $navbar = <<<'SCSS'
            .navbar-expand {
              %container-nesting { flex-wrap: nowrap; }
              > .container,
              > .container-fluid { @extend %container-nesting; }
              @each $size in (sm, md, lg, xl) {
                > .container-#{$size} { @extend %container-nesting; }
              }
            }
            SCSS;

            $loader = new MemoryLoader([
                '/layout/_containers.scss' => $containers,
                '/layout/_navbar.scss'     => $navbar,
                '/layout/_entry.scss'      => '@import "containers", "navbar";',
                '/_containers.scss'        => '.wrong-directory { color: red; }',
            ]);

            $compiler = new Compiler(new CompilerOptions(style: $style), $loader);
            $source   = $imported ? '@import "layout/entry";' : $containers . "\n" . $navbar;
            $css      = $compiler->compileString($source);

            if ($style === Style::COMPRESSED) {
                expect($css)->toBe(
                    '.container,.container-fluid,.container-xl,.container-lg,.container-md,.container-sm{width:100%}'
                    . '.navbar-expand>.container,.navbar-expand>.container-fluid,.navbar-expand>.container-sm,'
                    . '.navbar-expand>.container-md,.navbar-expand>.container-lg,.navbar-expand>.container-xl{flex-wrap:nowrap}',
                );

                return;
            }

            expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
            .container,
            .container-fluid,
            .container-xl,
            .container-lg,
            .container-md,
            .container-sm {
              width: 100%;
            }

            .navbar-expand > .container,
            .navbar-expand > .container-fluid,
            .navbar-expand > .container-sm,
            .navbar-expand > .container-md,
            .navbar-expand > .container-lg,
            .navbar-expand > .container-xl {
              flex-wrap: nowrap;
            }
            CSS);
        },
    )->with(['inline' => false, 'through nested imports' => true])->with(
        [Style::EXPANDED, Style::COMPRESSED],
    );

    it(
        'preserves extender rule groups and their original line breaks across imports',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_columns.scss' => <<<'SCSS'
                %column { width: 100%; }
                @each $size in (lg, xl) {
                  @for $i from 1 through 2 {
                    .col-#{$size}-#{$i} { @extend %column; }
                  }
                  .col-#{$size},
                  .col-#{$size}-auto { @extend %column; }
                }
                SCSS,
            ]));

            expect(
                $compiler->compileString('@import "external.css"; @import "columns";'),
            )->toEqualCss(
                /** @lang text */
                <<<'CSS'
                @import "external.css";
                .col-xl,
                .col-xl-auto, .col-xl-2, .col-xl-1, .col-lg,
                .col-lg-auto, .col-lg-2, .col-lg-1 {
                  width: 100%;
                }
                CSS,
            );
        },
    );

    it('keeps wrapped targets when imported extenders precede the target file', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_extenders.scss' => '.c { @extend .b; } .d { @extend .b; }',
            '/_base.scss'      => ".a,\n.b { color: red; }",
        ]));

        expect($compiler->compileString('@import "extenders", "base";'))->toEqualCss(
            /** @lang text */
            <<<'CSS'
            .a,
            .b,
            .c,
            .d {
              color: red;
            }
            CSS,
        );
    });

    it('keeps the line break of an extender from another module', function () {
        $compiler = new Compiler(
            loader: new MemoryLoader(['/_base.scss' => '%base { color: red; }']),
        );

        expect($compiler->compileString(<<<'SCSS'
        @use "base";
        .first,
        .second { @extend %base; }
        SCSS))->toEqualCss(/** @lang text */ <<<'CSS'
        .first,
        .second {
          color: red;
        }
        CSS);
    });

    it('carries an extender line break through a transitive legacy import chain', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_base.scss'   => '%base { color: red; }',
            '/_bridge.scss' => '.bridge { @extend %base; }',
            '/_parts.scss'  => ".first,\n.second { @extend .bridge; }",
        ]));

        expect($compiler->compileString('@import "base", "bridge", "parts";'))->toEqualCss(
            /** @lang text */
            <<<'CSS'
            .bridge, .first,
            .second {
              color: red;
            }
            CSS,
        );
    });
});
