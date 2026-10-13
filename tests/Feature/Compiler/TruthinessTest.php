<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Sass value truthiness', function () {
    it('preserves truthiness across flow control, conditional functions, and logical operators', function () {
        $source = <<<'SCSS'
        @function choose($value) {
          @if $value { @return yes; }
          @return no;
        }
        .test {
          boolean: choose(false);
          null-value: choose(null);
          zero: choose(0);
          empty-string: choose('');
          string-false: choose('false');
          empty-list: choose(());
          false-list: choose((false, null));
          false-map: choose((key: false));
          legacy-if: if(0, yes, no);
          modern-if: if(sass(()): yes; else: no);
          and-value: 0 and kept;
          or-value: false or kept;
          not-null: not null;
          not-list: not (false, null);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .test {
          boolean: no;
          null-value: no;
          zero: yes;
          empty-string: yes;
          string-false: yes;
          empty-list: yes;
          false-list: yes;
          false-map: yes;
          legacy-if: yes;
          modern-if: yes;
          and-value: kept;
          or-value: kept;
          not-null: true;
          not-list: false;
        }
        CSS;
        
        $compiler = new Compiler();

        expect($compiler->compileString($source))->toEqualCss($expected)
            ->and($compiler->compileString($source))->toEqualCss($expected);
    });
});
