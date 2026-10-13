<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Ready Sass value comparison', function () {
    it('preserves comparison across variables, functions, conditions, and repeated compilations', function () {
        $source = <<<'SCSS'
        @use 'sass:meta';
        @function equal($left, $right) {
          @if $left == $right { @return yes; }
          @return no;
        }
        $first: (size: (1in, red), enabled: [false, null]);
        $second: (enabled: [false, null], size: (96px, #ff0000));
        .test {
          units: 1in == 96px;
          order: 1in > 95px;
          maps: $first == $second;
          function: equal($first, $second);
          list-separator: (a b) == (a, b);
          list-brackets: [a, b] != (a, b);
          colors: rgb(255, 0, 0) == red;
          reference: meta.get-function('equal') == meta.get-function('equal');
          legacy: if($first == $second, yes, no);
          modern: if(sass($first == $second and 1in > 95px): yes; else: no);
          logical: $first != $second or 1in >= 96px;
        }
        SCSS;

        /** @lang text */
        $expected = <<<'CSS'
        .test {
          units: true;
          order: true;
          maps: true;
          function: yes;
          list-separator: false;
          list-brackets: true;
          colors: true;
          reference: true;
          legacy: yes;
          modern: yes;
          logical: true;
        }
        CSS;

        /** @lang text */
        $otherExpected = <<<'CSS'
        .other {
          result: true;
        }
        CSS;
        
        $compiler = new Compiler();

        expect($compiler->compileString($source))->toEqualCss($expected)
            ->and($compiler->compileString('.other { result: 2cm <= 20mm; }'))
            ->toEqualCss($otherExpected)
            ->and($compiler->compileString($source))->toEqualCss($expected);
    });
});
