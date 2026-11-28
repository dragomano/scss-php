<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Parser\Syntax;

describe('Dashed map keys', function () {
    it('evaluates unquoted dashed keys and nested values', function () {
        $source = <<<'SCSS'
        @use 'sass:map';
        @use 'sass:meta';
        $gap: 2px;
        $tokens: (--token:$gap * 2, --nested: (--gap: 3px), ordinary: true);

        .result {
          type: meta.type-of($tokens);
          token: map.get($tokens, --token);
          gap: map.get($tokens, --nested, --gap);
          has-key: map.has-key($tokens, --token);
          ordinary: map.get($tokens, ordinary);
        }
        SCSS;

        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .result {
          type: map;
          token: 4px;
          gap: 3px;
          has-key: true;
          ordinary: true;
        }
        CSS);
    });

    it('emits custom properties from merged maps with dashed keys', function () {
        $source = <<<'SCSS'
        @use 'sass:map';

        @mixin tokens($map) {
          @each $property, $value in $map { #{$property}: #{$value}; }
        }

        $card-tokens: map.merge((
          --card-spacer-x: var(--spacer-6),
          --card-border-width: 1px,
          --card-bg: inherit,
        ), (--card-bg: var(--bg-body)));

        .card { @include tokens($card-tokens); }
        SCSS;

        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .card {
          --card-spacer-x: var(--spacer-6);
          --card-border-width: 1px;
          --card-bg: var(--bg-body);
        }
        CSS);
    });

    it('supports interpolated dashed keys alongside quoted keys', function () {
        $source = <<<'SCSS'
        @use 'sass:map';
        $name: gap;
        $tokens: (--#{$name}: 1px, "--quoted": 2px);

        .result {
          gap: map.get($tokens, --gap);
          quoted: map.get($tokens, --quoted);
        }
        SCSS;

        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .result {
          gap: 1px;
          quoted: 2px;
        }
        CSS);
    });

    it('preserves raw custom property values containing colons', function (Syntax $syntax) {
        $source = <<<'CSS'
        .raw {
          --literal:--x:1px;
          --fallback:var(--x,--y);
          --quoted:"--x:1px";
          --pseudo::test;
          --spaced : :value;
        }
        CSS;

        expect((new Compiler())->compileString($source, $syntax))->toEqualCss(
            /** @lang text */
            <<<'CSS'
            .raw {
              --literal:--x:1px;
              --fallback:var(--x,--y);
              --quoted:"--x:1px";
              --pseudo::test;
              --spaced: :value;
            }
            CSS,
        );
    })->with([Syntax::SCSS, Syntax::CSS]);
});
