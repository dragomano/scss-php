<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\ExtendOutsideStyleRuleException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Loader;
use Tests\Support\ArrayLogger;

describe('Compiler', function () {
    beforeEach(function () {
        $this->logger   = new ArrayLogger();
        $this->compiler = new Compiler(logger: $this->logger);
    });

    describe('compileString()', function () {
        it('supports @extend when extender is declared after base selector', function () {
            $source = <<<'SCSS'
            .base {
              color: red;
            }

            .first {
              @extend .base;
            }

            .second {
              @extend .base;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .base, .second, .first {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('supports transitive @extend chains', function () {
            $source = <<<'SCSS'
            .a {
              color: red;
            }

            .b {
              @extend .a;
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

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('supports @extend target as selector list of simple selectors', function () {
            $source = <<<'SCSS'
            .message {
              color: red;
            }

            .info {
              background: green;
            }

            .alert {
              @extend .message, .info;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .message, .alert {
              color: red;
            }

            .info, .alert {
              background: green;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('throws when @extend target is a compound selector', function () {
            $source = <<<'SCSS'
            .message {
              color: red;
            }

            .alert {
              @extend .main.message;
            }
            SCSS;

            expect(fn() => $this->compiler->compileString($source))
                ->toThrow(SassErrorException::class, 'Compound selectors may not be extended');
        });

        it('throws when @extend target is a complex selector', function () {
            $source = <<<'SCSS'
            .message {
              color: red;
            }

            .alert {
              @extend .main .message;
            }
            SCSS;

            expect(fn() => $this->compiler->compileString($source))
                ->toThrow(SassErrorException::class, 'Complex selectors may not be extended');
        });

        it('supports @extend without trailing semicolon', function () {
            $source = <<<'SCSS'
            .base {
              color: red;
            }

            .alert {
              @extend .base
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .base, .alert {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('silently ignores missing target when @extend is optional', function () {
            $source = <<<'SCSS'
            .base {
              color: red;
            }

            .alert {
              @extend .missing !optional;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .base {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('still throws for a missing private placeholder target', function () {
            $source = <<<'SCSS'
            .alert {
              @extend %-missing;
            }
            SCSS;

            expect(fn() => $this->compiler->compileString($source))
                ->toThrow(SassErrorException::class, 'The target selector was not found.');
        });

        it('throws when @extend crosses media query boundaries', function () {
            $source = <<<'SCSS'
            @media screen and (max-width: 600px) {
              .error--serious {
                @extend .error;
              }
            }

            .error {
              border: 1px #f00;
              background-color: #fdd;
            }
            SCSS;

            expect(fn() => $this->compiler->compileString($source))
                ->toThrow(
                    SassErrorException::class,
                    'You may not @extend selectors across media queries.',
                );
        });

        it(
            'throws when the same selector is extended from different media queries',
            function () {
                $source = <<<'SCSS'
                @media screen {
                  a {@extend b !optional}
                }

                @media print {
                  a {@extend b !optional}
                }
                SCSS;

                expect(fn() => $this->compiler->compileString($source))
                    ->toThrow(
                        SassErrorException::class,
                        'You may not @extend the same selector from within different media queries.',
                    );
            },
        );

        it(
            'throws when the same selector extends an undefined private placeholder from different media queries',
            function () {
                $source = <<<'SCSS'
                @media screen {
                  a {@extend %-foo !optional}
                }

                @media print {
                  a {@extend %-foo !optional}
                }
                SCSS;

                expect(fn() => $this->compiler->compileString($source))
                    ->toThrow(
                        SassErrorException::class,
                        'You may not @extend the same selector from within different media queries.',
                    );
            },
        );

        it(
            'skips a bogus-combinator extender inside a media query without treating it as a real extend',
            function () {
                $source = <<<'SCSS'
                @media screen {
                  a > > b {
                    @extend .x;
                  }
                }

                .x {
                  c: d;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .x {
                  c: d;
                }
                CSS;

                expect($this->compiler->compileString($source))->toEqualCss($expected);
            },
        );

        it(
            'throws when extending a rule declared outside media from an inner context',
            function () {
                $source = <<<'SCSS'
                .error {
                  border: 1px #f00;
                }

                @media print {
                  .note {
                    @extend .error;
                  }
                }
                SCSS;

                expect(fn() => $this->compiler->compileString($source))
                    ->toThrow(
                        SassErrorException::class,
                        'You may not @extend selectors across media queries.',
                    );
            },
        );

        it('extends universal selector', function () {
            $source = <<<'SCSS'
            .m {
              @extend *;
            }

            * {
              color: red;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            *, .m {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('extends namespaced universal selector', function () {
            $source = <<<'SCSS'
            .m {
              @extend svg|*;
            }

            svg|* {
              fill: blue;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            svg|*, .m {
              fill: blue;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('extends simple selectors inside pseudo-classes', function () {
            $source = <<<'SCSS'
            .error:hover {
              background-color: #fee;
            }

            .error--serious {
              @extend .error;
              border-width: 3px;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .error:hover, .error--serious:hover {
              background-color: #fee;
            }

            .error--serious {
              border-width: 3px;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it(
            'extends nested selectors without generating impossible or redundant combinations',
            function () {
                $source = <<<'SCSS'
                .content nav.sidebar {
                  @extend .info;
                }

                p.info {
                  background-color: #dee9fc;
                }

                .guide .info {
                  border: 1px solid rgba(#000, 0.8);
                  border-radius: 2px;
                }

                main.content .info {
                  font-size: 0.8em;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                p.info {
                  background-color: #dee9fc;
                }

                .guide .info, .guide .content nav.sidebar, .content .guide nav.sidebar {
                  border: 1px solid rgba(0, 0, 0, 0.8);
                  border-radius: 2px;
                }

                main.content .info, main.content nav.sidebar {
                  font-size: 0.8em;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it('combines independent extends within a complex selector', function () {
            $source = <<<'SCSS'
            .a .b {
              color: red;
            }

            .x {
              @extend .a;
            }

            .y {
              @extend .b;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .a .b, .a .y, .x .b, .x .y {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('preserves compound selector order when combining extends', function () {
            $source = <<<'SCSS'
            .a.b {
              color: red;
            }

            .x {
              @extend .a;
            }

            .y {
              @extend .b;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .a.b, .a.y, .b.x, .x.y {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('extends repeated occurrences of the same target selector', function () {
            $source = <<<'SCSS'
            .error .error {
              color: red;
            }

            .serious {
              @extend .error;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .error .error, .serious .error, .error .serious, .serious .serious {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it(
            'weaves ancestor chains when extending selectors that contain combinators',
            function () {
                $source = <<<'SCSS'
                .layout > .warning .title {
                  color: red;
                }

                .sidebar .notice {
                  @extend .warning;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .layout > .warning .title, .sidebar .layout > .notice .title {
                  color: red;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it(
            'keeps source line breaks in combinator selector lists when other rules use @extend',
            function () {
                $source = <<<'SCSS'
                .article {
                  color: red;
                }

                .layout {
                  .a+.b,
                  .c+.d {
                    margin: 0;
                  }
                }

                .featured {
                  @extend .article;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .article, .featured {
                  color: red;
                }

                .layout .a + .b,
                .layout .c + .d {
                  margin: 0;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it('supports transitive extends through placeholders', function () {
            $source = <<<'SCSS'
            %base {
              color: red;
            }

            .button {
              @extend %base;
            }

            .primary-button {
              @extend .button;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .button, .primary-button {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it(
            'combines child combinator replacements across multiple extend targets',
            function () {
                $source = <<<'SCSS'
                .container > .item {
                  color: red;
                }

                .panel {
                  @extend .container;
                }

                .entry {
                  @extend .item;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .container > .item, .container > .entry, .panel > .item, .panel > .entry {
                  color: red;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it('supports exact extend chains that end in compound selectors', function () {
            $source = <<<'SCSS'
            .button {
              color: red;
            }

            .primary {
              @extend .button;
            }

            .large.primary {
              @extend .primary;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .button, .primary, .large.primary {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('propagates placeholder extends into compound extenders', function () {
            $source = <<<'SCSS'
            %base .title {
              color: red;
            }

            .card {
              @extend %base;
            }

            .featured.card {
              @extend .card;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .card .title {
              color: red;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it('uses heuristic interleaving for complex ancestor chains in @extend', function () {
            $source = <<<'SCSS'
            header .warning li {
              font-weight: bold;
            }

            aside .notice dd {
              @extend li;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            header .warning li, header .warning aside .notice dd, aside .notice header .warning dd {
              font-weight: bold;
            }
            CSS;

            $css = $this->compiler->compileString($source);

            expect($css)->toEqualCss($expected);
        });

        it(
            'does not render placeholder selectors and only emits extended placeholders',
            function () {
                $source = <<<'SCSS'
                %message-shared {
                  border: 1px solid #ccc;
                  padding: 10px;
                  color: #333;
                }

                %equal-heights {
                  display: flex;
                  flex-wrap: wrap;
                }

                .message {
                  @extend %message-shared;
                }

                .success {
                  @extend %message-shared;
                  border-color: green;
                }

                .error {
                  @extend %message-shared;
                  border-color: red;
                }

                .warning {
                  @extend %message-shared;
                  border-color: yellow;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .warning, .error, .success, .message {
                  border: 1px solid #ccc;
                  padding: 10px;
                  color: #333;
                }

                .success {
                  border-color: green;
                }

                .error {
                  border-color: red;
                }

                .warning {
                  border-color: yellow;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it(
            'orders placeholder extenders in reverse declaration order like dart sass',
            function () {
                $source = <<<'SCSS'
                %toolbelt {
                  box-sizing: border-box;
                  border-top: 1px rgba(#000, .12) solid;
                  padding: 16px 0;
                  width: 100%;

                  &:hover { border: 2px rgba(#000, .5) solid; }
                }

                .action-buttons {
                  @extend %toolbelt;
                  color: #4285f4;
                }

                .reset-buttons {
                  @extend %toolbelt;
                  color: #cddc39;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .reset-buttons, .action-buttons {
                  box-sizing: border-box;
                  border-top: 1px rgba(0, 0, 0, 0.12) solid;
                  padding: 16px 0;
                  width: 100%;
                }
                .reset-buttons:hover, .action-buttons:hover {
                  border: 2px rgba(0, 0, 0, 0.5) solid;
                }

                .action-buttons {
                  color: #4285f4;
                }

                .reset-buttons {
                  color: #cddc39;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it(
            'orders many simple extenders in reverse declaration order like dart sass',
            function () {
                $source = <<<'SCSS'
                .s {
                  color: red;
                }

                @for $i from 1 through 1000 {
                  .c#{$i} {
                    @extend .s;
                  }
                }
                SCSS;

                $selectors = array_map(
                    static fn(int $index): string => '.c' . $index,
                    range(1000, 1),
                );

                $expected = /** @lang text */ '.s, ' . implode(', ', $selectors) . <<<'CSS'
                 {
                  color: red;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it(
            'omits placeholder-only rules and placeholder parts in mixed selector lists without extends',
            function () {
                $source = <<<'SCSS'
                .alert:hover, %strong-alert {
                  font-weight: bold;
                }

                %strong-alert:hover {
                  color: red;
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                .alert:hover {
                  font-weight: bold;
                }
                CSS;

                $css = $this->compiler->compileString($source);

                expect($css)->toEqualCss($expected);
            },
        );

        it('omits invalid repeated combinators from emitted css', function () {
            $source = <<<'SCSS'
            div > > .case {
              color: red;
            }
            SCSS;

            expect($this->compiler->compileString($source))->toEqualCss('');
        });

        it(
            'treats private placeholders from other modules as unavailable extend targets',
            function () {
                $tmpDir = sys_get_temp_dir() . '/dart-sass-private-placeholder-' . uniqid(
                    '',
                    true,
                );
                mkdir(
                    $tmpDir,
                    0777,
                    true,
                );

                $modulePath = $tmpDir . '/_private.scss';
                file_put_contents($modulePath, <<<'SCSS'
                %-hidden {
                  color: red;
                }
                SCSS);

                try {
                    $compiler = new Compiler(loader: new Loader([
                        $tmpDir,
                    ]), logger: $this->logger);

                    $source = <<<'SCSS'
                    @use 'private';

                    .case {
                      @extend %-hidden;
                    }
                    SCSS;

                    expect(fn() => $compiler->compileString($source))
                        ->toThrow(
                            SassErrorException::class,
                            'The target selector was not found.',
                        );
                } finally {
                    if (file_exists($modulePath)) {
                        unlink($modulePath);
                    }

                    if (is_dir($tmpDir)) {
                        rmdir($tmpDir);
                    }
                }
            },
        );

        it(
            'collects extensions through mixin content with its call-site variables and media context',
            function () {
                $scss = <<<'SCSS'
                @function viewport($limit) {
                  @return $limit + 36px;
                }

                @mixin media-up($min, $width: $min) {
                  @media (min-width: $width) {
                    @content($min);
                  }
                }

                @each $name, $limit in (sm: 540px, md: 720px) {
                  $min: viewport($limit);

                  @include media-up($min: $min) using ($min) {
                    %container-#{$name} {
                      min-width: $min;
                      max-width: $limit;
                    }

                    .container {
                      @extend %container-#{$name};
                    }
                  }
                }
                SCSS;

                $expected = /** @lang text */ <<<'CSS'
                @media (min-width: 576px) {
                  .container {
                    min-width: 576px;
                    max-width: 540px;
                  }
                }
                @media (min-width: 756px) {
                  .container {
                    min-width: 756px;
                    max-width: 720px;
                  }
                }
                CSS;

                expect($this->compiler->compileString($scss))->toEqualCss($expected);
            },
        );

        it(
            'extends a placeholder from content directly inside the including rule',
            function () {
                $scss = <<<'SCSS'
                @mixin wrapper {
                  @content;
                }

                %panel { color: red; }

                .panel {
                  @include wrapper {
                    @extend %panel;
                  }
                }
                SCSS;

                expect($this->compiler->compileString($scss))->toEqualCss(
                    /** @lang text */
                    <<<'CSS'
                    .panel {
                      color: red;
                    }
                    CSS,
                );
            },
        );

        it('rejects extensions emitted by a mixin without a style rule', function () {
            $scss = <<<'SCSS'
            @mixin extend-panel { @extend %panel; }
            %panel { color: red; }
            @include extend-panel;
            SCSS;

            expect(fn() => $this->compiler->compileString($scss))
                ->toThrow(ExtendOutsideStyleRuleException::class);
        });

        it(
            'reports a missing mixin argument when rendering a call that could not be collected',
            function () {
                $scss = <<<'SCSS'
                @mixin wrapper($required) { @content; }
                %panel { color: red; }
                @include wrapper {
                  .panel { @extend %panel; }
                }
                SCSS;

                expect(fn() => $this->compiler->compileString($scss))
                    ->toThrow(MissingArgumentException::class);
            },
        );

        it('rejects a compound extend target inside mixin content', function () {
            $scss = <<<'SCSS'
            @mixin wrapper { @content; }
            .base.active { color: red; }

            .panel {
              @include wrapper { @extend .base.active; }
            }
            SCSS;

            expect(fn() => $this->compiler->compileString($scss))
                ->toThrow(SassErrorException::class, 'Compound selectors may not be extended.');
        });

        it('keeps different media arguments in separate extend contexts', function () {
            $scss = <<<'SCSS'
            @mixin media-up($min) {
              @media (min-width: $min) { @content; }
            }

            @include media-up(576px) {
              %panel { color: red; }
              .first { @extend %panel; }
            }

            @include media-up(768px) {
              %panel { color: blue; }
              .second { @extend %panel; }
            }
            SCSS;

            expect(fn() => $this->compiler->compileString($scss))
                ->toThrow(
                    SassErrorException::class,
                    'You may not @extend selectors across media queries.',
                );
        });

        it('compiles many @extend directives without performance regression', function () {
            $scss = /** @lang text */ <<<'SCSS'
            @use "sass:math";
            @for $i from 1 through 30 {
              .a-#{$i} {
                %ph-#{$i} {color: red}
              }
              @for $j from 1 through 30 {
                .b-#{$i}-#{$j} {
                  @extend %ph-#{$i};
                  width: math.div($i * 100%, $j);
                }
              }
            }
            SCSS;

            $start   = hrtime(true);
            $css     = $this->compiler->compileString($scss);
            $elapsed = (hrtime(true) - $start) / 1e9;

            expect($css)->toContain('.a-1 .b-1-1')
                ->and($css)->toContain('.a-30 .b-30-30')
                ->and($elapsed)->toBeLessThan(3.0);
        })->group('performance');
    });
});
