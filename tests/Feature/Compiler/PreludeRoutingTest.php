<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('CSS prelude workflows', function () {
    it('evaluates variables and arithmetic in media feature operands', function () {
        expect(
            (new Compiler())->compileString(
                '$width: 3px; @media screen and (min-width: $width + 2px) { .a { width: 1px; } }',
            ),
        )->toEqualCss(
            /** @lang text */
            <<<'CSS'
            @media screen and (min-width: 5px) {
              .a {
                width: 1px;
              }
            }
            CSS,
        );
    });

    it('compiles interpolated and merged media preludes', function (string $source) {
        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        @media screen and (min-width: 2px) {
          .a {
            color: red;
          }
        }
        CSS);
    })->with([
        'interpolated feature name' => [
            '$feature: "min-width"; @media screen and (#{$feature}: 2px) { .a { color: red; } }',
        ],
        'nested directive' => [
            '@media screen { @media (min-width: 2px) { .a { color: red; } } }',
        ],
        'included media inside a parent media rule' => [
            '@mixin nested { @media (min-width: 2px) { color: red; } } .a { @media screen { @include nested; } }',
        ],
    ]);

    it('resolves supports feature interpolation and declaration values', function () {
        expect(
            (new Compiler())->compileString(
                '$feature: display; $value: grid; @supports (#{$feature}: $value) and (width: 2 * 3px) { .a { color: red; } }',
            ),
        )->toEqualCss(
            /** @lang text */
            <<<'CSS'
            @supports (display: grid) and (width: 6px) {
              .a {
                color: red;
              }
            }
            CSS,
        );
    });

    it('resolves media feature operands of a CSS import', function () {
        expect(
            (new Compiler())->compileString(
                '$width: 4px; @import "a.css" screen and (min-width: $width + 2px);',
            ),
        )
            ->toEqualCss('@import "a.css" screen and (min-width: 6px);');
    });
});
