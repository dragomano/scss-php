<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

describe('Ready Sass value comparison', function () {
    it(
        'preserves decoded string case and whitespace across value consumers',
        function (Style $style) {
            $source = <<<'SCSS'
            @use 'sass:list';
            @use 'sass:map';
            @function same($left, $right) { @return $left == $right; }
            $values: ("A": upper, "a": lower);
            .test {
              case: "A" == "a";
              leading: " a" == "a";
              trailing: "a " == "a";
              internal: "a  b" == "a b";
              quoted: "same" == same;
              escaped: "\61" == "a";
              unicode: "😀A" == "😀a";
              normalization: "é" == "é";
              nested-list: ("A",) == ("a",);
              map-key: ("A": 1) == ("a": 1);
              map-value: (key: "A") == (key: "a");
              lookup: map.get($values, "A"), map.get($values, "a");
              index: list.index(("A", "a"), "a");
              function: same("A", "a");
              css-argument-case: custom("A") == custom("a");
              calculation-variable-case: calc(var(--X) + 1px) == calc(var(--x) + 1px);
              @if "A" == "a" { condition: wrong; }
              @else { condition: exact; }
            }
            SCSS;

            /** @lang text */
            $expected = <<<'CSS'
            .test {
              case: false;
              leading: false;
              trailing: false;
              internal: false;
              quoted: true;
              escaped: true;
              unicode: false;
              normalization: false;
              nested-list: false;
              map-key: false;
              map-value: false;
              lookup: upper, lower;
              index: 2;
              function: false;
              css-argument-case: false;
              calculation-variable-case: false;
              condition: exact;
            }
            CSS;

            /** @lang text */
            $otherExpected = <<<'CSS'
            .other {
              result: true;
            }
            CSS;

            if ($style === Style::COMPRESSED) {
                $expected = '.test{case:false;leading:false;trailing:false;internal:false;quoted:true;escaped:true;unicode:false;normalization:false;nested-list:false;map-key:false;map-value:false;lookup:upper,lower;index:2;function:false;css-argument-case:false;calculation-variable-case:false;condition:exact}';
                $otherExpected = '.other{result:true}';
            }

            $compiler = new Compiler(new CompilerOptions(style: $style));

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString('.other { result: "same" == same; }'))
                ->toEqualCss($otherExpected)
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with(Style::cases());

    it(
        'preserves comparison across variables, functions, conditions, and repeated compilations',
        function () {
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
        },
    );
});
