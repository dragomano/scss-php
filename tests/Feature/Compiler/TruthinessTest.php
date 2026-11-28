<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Sass value truthiness', function () {
    it(
        'preserves truthiness across flow control, conditional functions, and logical operators',
        function () {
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
        },
    );

    it(
        'skips invalid operands and unselected branches across conditional workflows',
        function () {
            $source = <<<'SCSS'
            @use "sass:meta";
            @function fail() { @error "must not execute"; }
            .test {
              false-and: false and fail();
              null-and: meta.inspect(null and $missing);
              zero-or: 0 or fail();
              empty-string-or: meta.inspect("" or $missing);
              empty-list-or: meta.inspect(() or fail());
              quoted-false-or: "false" or fail();
              not-string: not "false";
              legacy-if: if(false, fail(), kept);
              modern-if: if(sass(true): kept; else: fail());
              @if false and fail() { flow: failed; }
              @else { flow: kept; }
              @while false and fail() { loop: failed; }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              false-and: false;
              null-and: null;
              zero-or: 0;
              empty-string-or: "";
              empty-list-or: ();
              quoted-false-or: "false";
              not-string: false;
              legacy-if: kept;
              modern-if: kept;
              flow: kept;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('keeps quoted logical words as list values', function () {
        $source = <<<'SCSS'
        .test {
          words: "left" "or" "right";
          unary: "not" false;
          keywords: "and" "or" "not";
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .test {
          words: "left" "or" "right";
          unary: "not" false;
          keywords: "and" "or" "not";
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'resolves arithmetic and plain list operands after selecting a logical branch',
        function () {
            $source = <<<'SCSS'
            .test {
              division: true and (3/4);
              arithmetic: false or (1 + 2 * 3);
              space: alpha beta or true;
              and-space: true and alpha beta;
              negated-space: not alpha beta;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              division: 0.75;
              arithmetic: 7;
              space: alpha beta;
              and-space: alpha beta;
              negated-space: false beta;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'evaluates logical operands once in order and preserves the selected values',
        function () {
            $source = <<<'SCSS'
            @use "sass:list";
            @use "sass:meta";
            $calls: ();
            @function touch($label, $value) {
              $calls: list.append($calls, $label, comma) !global;
              @return $value;
            }
            .test {
              left: touch(left, 0) or touch(skipped, bad);
              right: touch(false-left, false) or touch(right, [false, null]);
              null-right: meta.inspect(touch(true-left, true) and touch(null-right, null));
              precedence: true or false and touch(skipped-again, bad);
              calls: meta.inspect($calls);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              left: 0;
              right: [false];
              null-right: null;
              precedence: true;
              calls: left, false-left, right, true-left, null-right;
            }
            CSS;

            $compiler = new Compiler();

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    );
});
