<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Loader;
use Tests\Support\ArrayLogger;
use Tests\Support\MemoryLoader;

describe('Compiler extend module graph', function () {
    beforeEach(function () {
        $this->logger = new ArrayLogger();
    });

    it(
        'applies extends from imported modules and resolves import branches across shared sub modules',
        function () {
            $tmpDir = sys_get_temp_dir() . '/scss-php-modgraph-' . uniqid('', true);

            mkdir(
                $tmpDir,
                0777,
                true,
            );

            file_put_contents($tmpDir . '/_shared.scss', <<<'SCSS'
            .sh {
              color: blue;
            }
            SCSS);

            file_put_contents($tmpDir . '/_sub.scss', <<<'SCSS'
            .sub {
              @extend .z;
            }

            .z {
              color: lime;
            }

            .sub2 {
              padding: 1px;
            }
            SCSS);

            file_put_contents($tmpDir . '/_c.scss', <<<'SCSS'
            @use '_shared';
            @import '_sub';
            .c1 {
              color: yellow;
            }
            SCSS);

            file_put_contents($tmpDir . '/_a.scss', <<<'SCSS'
            @use '_shared';
            @import '_c';
            SCSS);

            file_put_contents($tmpDir . '/_b2.scss', <<<'SCSS'
            @import '_c';
            SCSS);

            file_put_contents($tmpDir . '/_shared2.scss', <<<'SCSS'
            .sh2 {
              color: navy;
            }
            SCSS);

            file_put_contents($tmpDir . '/_b.scss', <<<'SCSS'
            @use '_shared2';
            @import '_d';
            SCSS);

            file_put_contents($tmpDir . '/_d.scss', <<<'SCSS'
            .d1 {
              margin: 0;
            }
            SCSS);

            file_put_contents($tmpDir . '/root.scss', <<<'SCSS'
            @use '_shared';
            @import '_a';
            @import '_b2';
            .target {
              color: red;
            }
            .every {
              @extend .target;
            }
            SCSS);

            $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

            $css = $compiler->compileString(@file_get_contents($tmpDir . '/root.scss'));

            expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
            .sh {
              color: blue;
            }

            .sh {
              color: blue;
            }

            .sh {
              color: blue;
            }

            .z, .sub {
              color: lime;
            }

            .sub2 {
              padding: 1px;
            }

            .c1 {
              color: yellow;
            }

            .sh {
              color: blue;
            }

            .z, .sub {
              color: lime;
            }

            .sub2 {
              padding: 1px;
            }

            .c1 {
              color: yellow;
            }

            .target, .every {
              color: red;
            }
            CSS);
        },
    );

    it('stops importing dependency chains beyond the maximum depth', function () {
        $tmpDir = sys_get_temp_dir() . '/scss-php-modchain-' . uniqid('', true);

        mkdir(
            $tmpDir,
            0777,
            true,
        );

        $count = 24;

        for ($i = 1; $i < $count; $i++) {
            file_put_contents(
                $tmpDir . "/_n$i.scss",
                "@import '_n" . ($i + 1) . "';\n.next-$i { padding: {$i}px; }",
            );
        }

        file_put_contents(
            $tmpDir . "/_n$count.scss",
            ".nth { margin: 0 }\n.tail { @extend .nth; }",
        );
        file_put_contents(
            $tmpDir . '/root.scss',
            ".base { color: red; }\n.every { @extend .base; }\n@import '_n1';",
        );

        $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

        $css = $compiler->compileString(@file_get_contents($tmpDir . '/root.scss'));

        expect($css)->toContain('.every');
    });

    it('keeps extenders from import ancestors inside nested import branches', function () {
        $tmpDir = sys_get_temp_dir() . '/scss-php-modbranch-' . uniqid('', true);

        mkdir(
            $tmpDir,
            0777,
            true,
        );

        file_put_contents($tmpDir . '/_shared.scss', <<<'SCSS'
        .sh {
          color: blue;
        }
        SCSS);

        file_put_contents($tmpDir . '/_c.scss', <<<'SCSS'
        @use '_shared';
        .c1 {
          color: yellow;
        }
        SCSS);

        file_put_contents($tmpDir . '/_a.scss', <<<'SCSS'
        @use '_shared';
        @import '_c';
        .a1 {
          @extend .sh;
        }
        SCSS);

        file_put_contents($tmpDir . '/root.scss', <<<'SCSS'
        @use '_shared';
        @import '_a';
        .target {
          color: red;
        }
        SCSS);

        $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

        $css = $compiler->compileString(@file_get_contents($tmpDir . '/root.scss'));

        expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
        .sh, .a1 {
          color: blue;
        }

        .sh, .a1 {
          color: blue;
        }

        .sh, .a1 {
          color: blue;
        }

        .c1 {
          color: yellow;
        }

        .target {
          color: red;
        }
        CSS);
    });

    it(
        'keeps extenders from import ancestors when load-css re-renders the imported subtree',
        function () {
            $tmpDir = sys_get_temp_dir() . '/scss-php-modbranchcss-' . uniqid('', true);

            mkdir(
                $tmpDir,
                0777,
                true,
            );

            file_put_contents($tmpDir . '/_shared.scss', <<<'SCSS'
            .sh {
              color: blue;
            }
            SCSS);

            file_put_contents($tmpDir . '/_c.scss', <<<'SCSS'
            @use '_shared';
            .c1 {
              color: yellow;
            }
            SCSS);

            file_put_contents($tmpDir . '/_a.scss', <<<'SCSS'
            @use '_shared';
            @import '_c';
            .a1 {
              @extend .sh;
            }
            SCSS);

            file_put_contents($tmpDir . '/root.scss', <<<'SCSS'
            @use 'sass:meta';
            @use '_shared';
            @import '_a';
            @include meta.load-css('_a');
            .target {
              color: red;
            }
            SCSS);

            $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

            $css = $compiler->compileString(@file_get_contents($tmpDir . '/root.scss'));

            expect($css)->toEqualCss(/** @lang text */ <<<'CSS'
            .sh, .a1 {
              color: blue;
            }

            .sh, .a1 {
              color: blue;
            }

            .sh, .a1 {
              color: blue;
            }

            .c1 {
              color: yellow;
            }

            .sh, .a1 {
              color: blue;
            }

            .sh, .a1 {
              color: blue;
            }

            .c1 {
              color: yellow;
            }

            .target {
              color: red;
            }
            CSS);
        },
    );

    it(
        'fails compilation when module resolution raises an error inside the extend graph sweep',
        function () {
            $tmpDir = sys_get_temp_dir() . '/scss-php-modlint-' . uniqid('', true);

            mkdir(
                $tmpDir,
                0777,
                true,
            );

            file_put_contents(
                $tmpDir . '/root.scss',
                ".base { color: red; }\n@import 'missing-module';",
            );

            $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

            expect(fn() => $compiler->compileString(file_get_contents($tmpDir . '/root.scss')))
                ->toThrow(ModuleResolutionException::class);
        },
    );

    it(
        'merges import edges into the use-reachable load-css branch without promoting the imported module to a branch root',
        function () {
            $tmpDir = sys_get_temp_dir() . '/scss-php-modbranchuse-' . uniqid('', true);

            mkdir(
                $tmpDir,
                0777,
                true,
            );

            file_put_contents($tmpDir . '/_sub.scss', <<<'SCSS'
            .sub-x {
              color: green;
            }
            SCSS);

            file_put_contents($tmpDir . '/_a.scss', <<<'SCSS'
            @import '_sub';
            SCSS);

            file_put_contents($tmpDir . '/root.scss', <<<'SCSS'
            @use 'sass:meta';
            @use '_a';
            @include meta.load-css('_a');
            .base {
              color: red;
            }
            .every {
              @extend .base;
            }
            SCSS);

            $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

            $css = $compiler->compileString(@file_get_contents($tmpDir . '/root.scss'));

            expect($css)->toContain('.base, .every')
                ->and($css)->toContain('.sub-x');
        },
    );

    it(
        'abandons the extend graph when a dependency fails to parse during the sweep',
        function () {
            $tmpDir = sys_get_temp_dir() . '/scss-php-modparse-' . uniqid('', true);

            mkdir(
                $tmpDir,
                0777,
                true,
            );

            file_put_contents($tmpDir . '/_bad.scss', <<<'SCSS'
            .foo {
              color: red;
            }

            @use 'never-reached';
            SCSS);

            file_put_contents($tmpDir . '/root.scss', <<<'SCSS'
            @use 'bad';
            .base {
              color: red;
            }
            SCSS);

            $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

            expect(fn() => $compiler->compileString(file_get_contents($tmpDir . '/root.scss')))
                ->toThrow(CompilationSyntaxException::class);
        },
    );

    it('collects extends in the shared scope of a legacy import chain', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_names.scss' => <<<'SCSS'
            @function infix-for($name) {
              @return name-suffix($name);
            }
            SCSS,
            '/_settings.scss' => <<<'SCSS'
            $breakpoints: (sm: 576px, md: 768px) !default;
            $enable-dark-mode: true !default;
            SCSS,
            '/_theme.scss' => <<<'SCSS'
            @if $enable-dark-mode {
              $dark-colors: (bg: #111) !default;
            }
            SCSS,
            '/_boxes.scss' => <<<'SCSS'
            %box-vars {
              --box-color: #{map-get($dark-colors, bg)};
            }

            @each $name in map-keys($breakpoints) {
              .box#{infix-for($name)} {
                @extend %box-vars;
              }
            }
            SCSS,
        ]));

        $source = <<<'SCSS'
        @function name-suffix($name) {
          @return "-" + $name;
        }

        $dark-colors: (bg: #222) !default;
        @import 'names', 'settings', 'theme', 'boxes';
        SCSS;

        expect($compiler->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .box-md, .box-sm {
          --box-color: #222;
        }
        CSS);
    });

    it('iterates reassigned maps from legacy imports when collecting extends', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_palette.scss' => <<<'SCSS'
            $colors: () !default;
            $colors: map-merge(("blue": #007bff), $colors);
            $theme-colors: () !default;
            $theme-colors: map-merge(("primary": map-get($colors, "blue")), $theme-colors);
            SCSS,
            '/_tokens.scss' => <<<'SCSS'
            :root {
              @each $name, $value in $colors {
                --#{$name}: #{$value};
              }

              @each $name, $value in $theme-colors {
                --#{$name}: #{$value};
              }
            }

            %sample { display: block; }
            .preview { @extend %sample; }
            SCSS,
        ]));

        $source = <<<'SCSS'
        $colors: ("blue": #234567, "custom": #123456);
        @import "palette", "tokens";
        SCSS;

        expect($compiler->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        :root {
          --blue: #234567;
          --custom: #123456;
          --primary: #234567;
        }

        .preview {
          display: block;
        }
        CSS);
    });

    it('keeps sibling import extensions when another module cannot be collected', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_bounds.scss' => '$start: 1;',
            '/_module.scss' => <<<'SCSS'
            @use 'bounds';

            @for $i from bounds.$start through 1 {
              .module-#{$i} { color: blue; }
            }
            SCSS,
            '/_notice.scss' => '%base { color: red; } .notice { @extend %base; }',
        ]));

        expect($compiler->compileString('@use "module"; @import "notice";'))->toEqualCss(
            /** @lang text */
            <<<'CSS'
            .module-1 {
              color: blue;
            }

            .notice {
              color: red;
            }
            CSS,
        );
    });

    it(
        'reports a loop boundary error during rendering after the module is dropped from the extend graph',
        function () {
            $tmpDir = sys_get_temp_dir() . '/scss-php-modfor-' . uniqid('', true);

            mkdir(
                $tmpDir,
                0777,
                true,
            );

            file_put_contents($tmpDir . '/_loop.scss', <<<'SCSS'
            @for $i from oops through 1 {
              .x {
                color: red;
              }
            }
            SCSS);

            file_put_contents($tmpDir . '/root.scss', <<<'SCSS'
            @use 'loop';
            .base {
              color: red;
            }
            .every {
              @extend .base;
            }
            SCSS);

            $compiler = new Compiler(loader: new Loader([$tmpDir]), logger: $this->logger);

            expect(fn() => $compiler->compileString(file_get_contents($tmpDir . '/root.scss')))
                ->toThrow(InvalidLoopBoundaryException::class);
        },
    );

    it(
        'preserves root evaluation errors when collecting a combined import chain fails',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_parts.scss' => '.a { color: red; } .b { @extend .a; }',
            ]));

            expect(fn() => $compiler->compileString(<<<'SCSS'
            @import "parts";
            @for $i from oops through 1 {
              .x { color: red; }
            }
            SCSS))->toThrow(InvalidLoopBoundaryException::class);
        },
    );

    it(
        'keeps builtin module bindings when collecting a legacy import with extends',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_parts.scss' => '.base { color: red; } .part { @extend .base; }',
            ]));

            expect($compiler->compileString(<<<'SCSS'
            @use 'sass:math';
            @import 'parts';
            .wrapper { width: math.div(10px, 2); }
            SCSS))->toEqualCss(/** @lang text */ <<<'CSS'
            .base, .part {
              color: red;
            }

            .wrapper {
              width: 5px;
            }
            CSS);
        },
    );

    it('collects one copy of the extenders from a repeated import-only file', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_parts.import.scss' => ".first,\n.second { @extend .base; }",
        ]));

        expect($compiler->compileString(<<<'SCSS'
        .base { color: red; }
        @import 'parts', 'parts';
        SCSS))->toEqualCss(/** @lang text */ <<<'CSS'
        .base, .first,
        .second {
          color: red;
        }
        CSS);
    });
});
