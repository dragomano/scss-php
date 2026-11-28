<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Media query merging', function () {
    it('merges a compatible nested media query', function () {
        expect(
            (new Compiler())->compileString(
                '@media screen { @media (min-width: 2px) { .a { color: red; } } }',
            ),
        )
            ->toEqualCss(/** @lang text */ <<<'CSS'
            @media screen and (min-width: 2px) {
              .a {
                color: red;
              }
            }
            CSS);
    });

    it('omits empty intersections and keeps following rules', function (string $source) {
        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .tail {
          width: 1px;
        }
        CSS);
    })->with([
        'different positive types' => [
            '@media screen { @media print { .a { color: red; } } } .tail { width: 1px; }',
        ],
        'negated condition subset' => [
            '@media not screen and (color) { @media screen and (color) and (min-width: 2px) { .a { color: red; } } } .tail { width: 1px; }',
        ],
    ]);

    it(
        'keeps direct nested queries when their intersection cannot be represented',
        function () {
            expect(
                (new Compiler())->compileString(
                    '@media not screen { @media not print { .a { color: red; } } }',
                ),
            )
                ->toEqualCss(/** @lang text */ <<<'CSS'
                @media not screen {
                  @media not print {
                    .a {
                      color: red;
                    }
                  }
                }
                CSS);
        },
    );

    it('preserves cartesian product ordering of media lists', function () {
        expect(
            (new Compiler())->compileString(
                '@media screen, print { @media (color), (monochrome) { .a { width: 1px; } } }',
            ),
        )
            ->toEqualCss(/** @lang text */ <<<'CSS'
            @media screen and (color), screen and (monochrome), print and (color), print and (monochrome) {
              .a {
                width: 1px;
              }
            }
            CSS);
    });

    it(
        'preserves the existing include fallback for unrepresentable intersections',
        function () {
            expect(
                (new Compiler())->compileString(
                    '@mixin inner { @media not print { color: red; } } .a { @media not screen { @include inner; } }',
                ),
            )
                ->toEqualCss(/** @lang text */ <<<'CSS'
                @media not screen and not print {
                  .a {
                    color: red;
                  }
                }
                CSS);
        },
    );
});
