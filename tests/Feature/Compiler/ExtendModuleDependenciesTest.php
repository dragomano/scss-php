<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Tests\Support\ArrayLogger;
use Tests\Support\MemoryLoader;
use Tests\Support\RuntimeFactory;

describe('Extend module dependencies', function () {
    it(
        'collects extends using configured variables and callables through relative forwards',
        function (string $namespace, string $prefix) {
            $loader = new MemoryLoader([
                '/_settings.scss' => <<<'SCSS'
                $enabled: true !default;
                $sizes: (xs: 10rem) !default;
                SCSS,
                '/_helpers.scss' => <<<'SCSS'
                @use 'settings';
                @function name($key) { @return 'container-#{$key}'; }
                @mixin widths {
                  @each $key, $width in settings.$sizes {
                    @media (min-width: $width) {
                      %width-#{$key} { max-width: $width; }
                      .container, .container-#{$key} { @extend %width-#{$key}; }
                    }
                  }
                }
                SCSS,
                '/_api.scss' => "@forward 'settings'; @forward 'helpers';",
                '/layout/_containers.scss' => str_replace(
                    ['NAMESPACE', 'PREFIX'],
                    [$namespace, $prefix],
                    <<<'SCSS'
                    @use '../api' as NAMESPACE;
                    @if PREFIX$enabled {
                      .container { width: 100%; }
                      @each $key, $width in PREFIX$sizes {
                        .#{PREFIXname($key)} { @extend .container; }
                      }
                      @include PREFIXwidths;
                    }
                    SCSS,
                ),
            ]);

            $compiler = new Compiler(loader: $loader);
            $source   = <<<'SCSS'
            @use 'api' with ($sizes: (sm: 40rem, md: 60rem));
            @use 'layout/containers';
            SCSS;

            expect($compiler->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
            .container, .container-md, .container-sm {
              width: 100%;
            }

            @media (min-width: 40rem) {
              .container, .container-sm, .container-md {
                max-width: 40rem;
              }
            }
            @media (min-width: 60rem) {
              .container, .container-sm, .container-md {
                max-width: 60rem;
              }
            }
            CSS);
        },
    )->with([
        'wildcard'  => ['*', ''],
        'namespace' => ['api', 'api.'],
    ]);

    it(
        'collects content arguments and extends a global placeholder from a cascade layer',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_settings.scss' => '$prefixes: ("", "sm-", "md-");',
                '/_loops.scss' => <<<'SCSS'
                @use 'settings' as *;
                @mixin variants {
                  @each $prefix in $prefixes {
                    @content($prefix);
                  }
                }
                SCSS,
                '/_drawer.scss' => <<<'SCSS'
                @use 'loops';
                %drawer-tokens { --drawer-width: 20rem; }
                @layer components {
                  @include loops.variants using ($prefix, $suffix: drawer) {
                    .#{$prefix}#{$suffix} { @extend %drawer-tokens; }
                  }
                  .drawer { display: block; }
                }
                SCSS,
            ]));

            expect($compiler->compileString('@use "drawer";'))->toEqualCss(
                /** @lang text */
                <<<'CSS'
                .md-drawer, .sm-drawer, .drawer {
                  --drawer-width: 20rem;
                }

                @layer components {
                  .drawer {
                    display: block;
                  }
                }
                CSS,
            );
        },
    );

    it('keeps module mutations and diagnostics isolated during extend collection', function () {
        $logger   = new ArrayLogger();
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_settings.scss' => '$names: (small, large); $count: 0;',
            '/_variants.scss' => <<<'SCSS'
            @use 'settings' as *;
            @mixin variants {
              $count: $count + 1 !global;
              @each $name in $names {
                .#{$name} { @extend .base; }
              }
            }
            .base { color: red; }
            @include variants;
            .count { order: $count; }
            @warn 'module evaluated';
            SCSS,
        ]), logger: $logger);

        expect(
            $compiler->compileString('@use "variants"; @use "variants" as second;'),
        )->toEqualCss(
            /** @lang text */
            <<<'CSS'
            .base, .large, .small {
              color: red;
            }

            .count {
              order: 1;
            }
            CSS,
        );

        expect(array_filter(
            $logger->records,
            static fn(array $record): bool => $record['level'] === 'warning',
        ), )
            ->toHaveCount(1);
    });

    it('collects root extensions after loading wildcard dependencies', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_settings.scss' => '$names: (small, large); .base { color: red; }',
        ]));

        expect($compiler->compileString(<<<'SCSS'
        @use 'settings' as *;
        @each $name in $names { .#{$name} { @extend .base; } }
        SCSS))->toEqualCss(/** @lang text */ <<<'CSS'
        .base, .small, .large {
          color: red;
        }
        CSS);
    });

    it(
        'keeps root extensions when an unreachable load-css dependency cannot be collected',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_settings.scss' => '.base { color: red; }',
                '/_bad.scss' => <<<'SCSS'
                @use 'settings';
                @for $i from oops through 1 { .bad { @extend .base; } }
                SCSS,
            ]));

            expect($compiler->compileString(<<<'SCSS'
            @use 'sass:meta';
            @use 'settings';
            @if false { @include meta.load-css('bad'); }
            .active { @extend .base; }
            SCSS))->toEqualCss(/** @lang text */ <<<'CSS'
            .base, .active {
              color: red;
            }
            CSS);
        },
    );

    it('preserves media context while collecting module content', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_helpers.scss' => '@mixin content { @content; }',
            '/_cards.scss' => <<<'SCSS'
            @use 'helpers';
            @media (min-width: 40rem) {
              %token { color: red; }
              @include helpers.content { .card { @extend %token; } }
            }
            SCSS,
        ]));

        expect($compiler->compileString('@use "cards";'))->toEqualCss(/** @lang text */ <<<'CSS'
        @media (min-width: 40rem) {
          .card {
            color: red;
          }
        }
        CSS);
    });

    it('reports errors from dependent mixins during normal compilation', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_helpers.scss' => '@mixin broken($value: $missing) { .item { @extend .base; } }',
        ]));

        expect(
            fn() => $compiler->compileString(
                '@use "helpers"; .base { color: red; } @include helpers.broken;',
            ),
        )
            ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $missing');
    });

    it('bounds collection of circular forwards without losing root extensions', function () {
        $runtime = RuntimeFactory::createRuntime(loader: new MemoryLoader([
            '/_a.scss' => '@forward "b";',
            '/_b.scss' => '@forward "a";',
        ]));
        $ast = RuntimeFactory::parse(
            '@use "a"; .base { color: red; } .active { @extend .base; }',
        );

        $runtime->extendsGraph()->finalize(
            $ast,
            null,
            true,
        );

        expect($runtime->extends()->applyExtendsToSelector('.base'))->toBe('.base, .active');
    });
});
