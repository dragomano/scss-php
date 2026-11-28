<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Imported builtin functions', function () {
    it('preserves lexical imports, captured references and module exports', function (
        string $source,
        array $files,
        Style $style,
        ?string $error,
        string $expected,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style), loader: new MemoryLoader(
            $files,
            '/',
        ));

        if ($error !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($error, $expected);
            expect($compiler->compileString('.recovered { value: 2; }'))
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: 2;\n}" : '.recovered{value:2}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'builtin-imports-star-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:m-abs(-3);s:s-to-upper-case("abc");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              s: "ABC";
            }
            RESULT,
        ],
        'builtin-imports-star-values-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$x:-3;.a{v:m-abs($x);s:m-round(1 + 2.5);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              s: 4;
            }
            RESULT,
        ],
        'builtin-imports-star-query-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{yes:meta.function-exists("m-abs");no:meta.function-exists("m-ceil");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
            }
            RESULT,
        ],
        'builtin-imports-star-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$f:meta.get-function("m-abs");.a{v:meta.call($f,-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-normalized-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:m_abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-repeat-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@use "fw" as *;.a{v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-cached-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;@use "fw" as *;.a{v:m-abs(-3);equal:meta.get-function("m-abs")==meta.get-function("m-abs",$module:f);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              equal: true;
            }
            RESULT,
        ],
        'builtin-imports-star-nested-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@function value($x){@return m-abs($x);}.a{v:value(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-local-before-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@function m-abs($x){@return $x - 1;}.a{v:m-abs(-3);q:meta.call(meta.get-function("m-abs"),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: -4;
              q: -4;
            }
            RESULT,
        ],
        'builtin-imports-star-once-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$n:0;@function next(){$n:$n+1 !global;@return -3;}.a{v:m-abs(next());n:$n;}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              n: 1;
            }
            RESULT,
        ],
        'builtin-imports-star-hidden-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:meta.get-function("m-ceil");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'m-ceil\'.',
        ],
        'builtin-imports-star-global-priority-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:round(2.4);q:meta.call(meta.get-function("round"),2.4);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
              q: 2;
            }
            RESULT,
        ],
        'builtin-imports-import-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@import "fw";.a{v:m-abs(-3);s:s-to-upper-case("abc");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              s: "ABC";
            }
            RESULT,
        ],
        'builtin-imports-import-query-expanded' => [
            '@use "sass:meta";@use "sass:map";@import "fw";.a{yes:meta.function-exists("m-abs");q:meta.call(meta.get-function("m-abs"),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              q: 3;
            }
            RESULT,
        ],
        'builtin-imports-import-nested-expanded' => [
            '@use "sass:meta";@use "sass:map";.a{@import "fw";v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-import-own-expanded' => [
            '@use "sass:meta";@use "sass:map";@import "fw";@function m-abs($x){@return $x - 1;}.a{v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: -4;
            }
            RESULT,
        ],
        'builtin-imports-forward-only-expanded' => [
            '@use "sass:meta";@use "sass:map";@forward "fw";.a{v:meta.function-exists("m-abs");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'builtin-imports-star-export-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper" as w;.a{v:meta.inspect(meta.module-functions(w));q:w.value(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@use "fw" as *;@function value($x){@return m-abs($x);}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ("value": get-function("value"));
              q: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-hidden-export-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper" as w;.a{v:meta.function-exists("m-abs",$module:w);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@use "fw" as *;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'builtin-imports-import-export-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper" as w;.a{v:w.m-abs(-3);yes:meta.function-exists("m-abs",$module:w);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@import "fw";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              yes: true;
            }
            RESULT,
        ],
        'builtin-imports-star-closure-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@use "other" as o;.a{v:m-abs(-3);inner:o.value(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/other.scss' => '@use "fw" as *;@function m-abs($x){@return $x - 1;}@function value($x){@return m-abs($x);}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              inner: -4;
            }
            RESULT,
        ],
        'builtin-imports-star-isolation-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@use "other" as o;.a{v:meta.function-exists("m-abs");inner:o.has();}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/other.scss' => '@use "sass:meta";@function has(){@return meta.function-exists("m-abs");}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
              inner: false;
            }
            RESULT,
        ],
        'builtin-imports-star-saved-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$f:meta.get-function("m-abs");@function m-abs($x){@return $x - 1;}.a{old:meta.call($f,-3);new:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              old: 3;
              new: -4;
            }
            RESULT,
        ],
        'builtin-imports-star-unprefixed-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:round(1.6);yes:meta.function-exists("round");}',
            ['/fw.scss' => '@forward "sass:math" show round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
              yes: true;
            }
            RESULT,
        ],
        'builtin-imports-star-chain-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:t-m-abs(-3);q:meta.call(meta.get-function("t-m-abs"),-3);}',
            ['/fw.scss' => '@forward "base" as t-*;', '/base.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              q: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-mixin-rule-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@mixin value{v:m-abs(-3);}.a{@include value;}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-inline-preserves-forward-only-expanded' => [
            '@use "sass:meta";@use "sass:map";@forward "fw";.a{@import "other";yes:meta.function-exists("m-abs");v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/other.scss' => '.inner{x:1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a .inner {
              x: 1;
            }
            .a {
              yes: false;
              v: m-abs(-3);
            }
            RESULT,
        ],
        'builtin-imports-star-canonical-identity-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "sass:math";@use "fw" as *;.a{v:meta.get-function("round")==meta.get-function("round",$module:math);}',
            ['/fw.scss' => '@forward "sass:math" show round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'builtin-imports-import-repeat-expanded' => [
            '@use "sass:meta";@use "sass:map";@import "fw";@import "fw";.a{v:meta.call(meta.get-function("m-abs"),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-import-borrowed-closure-expanded' => [
            '@use "sass:meta";@use "sass:map";@import "wrapper";.a{v:value(-3);exists:meta.function-exists("m-abs");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@use "fw" as *;@function value($x){@return m-abs($x);}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              exists: false;
            }
            RESULT,
        ],
        'builtin-imports-star-named-spread-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$args:(number1:8,number2:2);.a{v:m-div($args...);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-div;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'builtin-imports-import-only-repeat-expanded' => [
            '@use "sass:meta";@use "sass:map";@import "fw";@import "fw";.a{v:m-abs(-3);}',
            ['/fw.import.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'builtin-imports-star-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:m-abs(-3);s:s-to-upper-case("abc");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;s:"ABC"}',
        ],
        'builtin-imports-star-values-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$x:-3;.a{v:m-abs($x);s:m-round(1 + 2.5);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;s:4}',
        ],
        'builtin-imports-star-query-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{yes:meta.function-exists("m-abs");no:meta.function-exists("m-ceil");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false}',
        ],
        'builtin-imports-star-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$f:meta.get-function("m-abs");.a{v:meta.call($f,-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-star-normalized-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:m_abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-star-repeat-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@use "fw" as *;.a{v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-star-cached-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;@use "fw" as *;.a{v:m-abs(-3);equal:meta.get-function("m-abs")==meta.get-function("m-abs",$module:f);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;equal:true}',
        ],
        'builtin-imports-star-nested-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@function value($x){@return m-abs($x);}.a{v:value(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-star-local-before-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@function m-abs($x){@return $x - 1;}.a{v:m-abs(-3);q:meta.call(meta.get-function("m-abs"),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:-4;q:-4}',
        ],
        'builtin-imports-star-once-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$n:0;@function next(){$n:$n+1 !global;@return -3;}.a{v:m-abs(next());n:$n;}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;n:1}',
        ],
        'builtin-imports-star-hidden-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:meta.get-function("m-ceil");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'m-ceil\'.',
        ],
        'builtin-imports-star-global-priority-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:round(2.4);q:meta.call(meta.get-function("round"),2.4);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:2;q:2}',
        ],
        'builtin-imports-import-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@import "fw";.a{v:m-abs(-3);s:s-to-upper-case("abc");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;s:"ABC"}',
        ],
        'builtin-imports-import-query-compressed' => [
            '@use "sass:meta";@use "sass:map";@import "fw";.a{yes:meta.function-exists("m-abs");q:meta.call(meta.get-function("m-abs"),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;q:3}',
        ],
        'builtin-imports-import-nested-compressed' => [
            '@use "sass:meta";@use "sass:map";.a{@import "fw";v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-import-own-compressed' => [
            '@use "sass:meta";@use "sass:map";@import "fw";@function m-abs($x){@return $x - 1;}.a{v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:-4}',
        ],
        'builtin-imports-forward-only-compressed' => [
            '@use "sass:meta";@use "sass:map";@forward "fw";.a{v:meta.function-exists("m-abs");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'builtin-imports-star-hidden-export-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper" as w;.a{v:meta.function-exists("m-abs",$module:w);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@use "fw" as *;'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'builtin-imports-import-export-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper" as w;.a{v:w.m-abs(-3);yes:meta.function-exists("m-abs",$module:w);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@import "fw";'],
            Style::COMPRESSED,
            null,
            '.a{v:3;yes:true}',
        ],
        'builtin-imports-star-closure-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@use "other" as o;.a{v:m-abs(-3);inner:o.value(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/other.scss' => '@use "fw" as *;@function m-abs($x){@return $x - 1;}@function value($x){@return m-abs($x);}'],
            Style::COMPRESSED,
            null,
            '.a{v:3;inner:-4}',
        ],
        'builtin-imports-star-isolation-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@use "other" as o;.a{v:meta.function-exists("m-abs");inner:o.has();}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/other.scss' => '@use "sass:meta";@function has(){@return meta.function-exists("m-abs");}'],
            Style::COMPRESSED,
            null,
            '.a{v:true;inner:false}',
        ],
        'builtin-imports-star-saved-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$f:meta.get-function("m-abs");@function m-abs($x){@return $x - 1;}.a{old:meta.call($f,-3);new:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{old:3;new:-4}',
        ],
        'builtin-imports-star-unprefixed-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:round(1.6);yes:meta.function-exists("round");}',
            ['/fw.scss' => '@forward "sass:math" show round;'],
            Style::COMPRESSED,
            null,
            '.a{v:2;yes:true}',
        ],
        'builtin-imports-star-chain-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;.a{v:t-m-abs(-3);q:meta.call(meta.get-function("t-m-abs"),-3);}',
            ['/fw.scss' => '@forward "base" as t-*;', '/base.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;q:3}',
        ],
        'builtin-imports-star-mixin-rule-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;@mixin value{v:m-abs(-3);}.a{@include value;}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-inline-preserves-forward-only-compressed' => [
            '@use "sass:meta";@use "sass:map";@forward "fw";.a{@import "other";yes:meta.function-exists("m-abs");v:m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/other.scss' => '.inner{x:1;}'],
            Style::COMPRESSED,
            null,
            '.a .inner{x:1}.a{yes:false;v:m-abs(-3)}',
        ],
        'builtin-imports-star-canonical-identity-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "sass:math";@use "fw" as *;.a{v:meta.get-function("round")==meta.get-function("round",$module:math);}',
            ['/fw.scss' => '@forward "sass:math" show round;'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'builtin-imports-import-repeat-compressed' => [
            '@use "sass:meta";@use "sass:map";@import "fw";@import "fw";.a{v:meta.call(meta.get-function("m-abs"),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'builtin-imports-import-borrowed-closure-compressed' => [
            '@use "sass:meta";@use "sass:map";@import "wrapper";.a{v:value(-3);exists:meta.function-exists("m-abs");}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;', '/wrapper.scss' => '@use "fw" as *;@function value($x){@return m-abs($x);}'],
            Style::COMPRESSED,
            null,
            '.a{v:3;exists:false}',
        ],
        'builtin-imports-star-named-spread-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as *;$args:(number1:8,number2:2);.a{v:m-div($args...);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-div;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'builtin-imports-import-only-repeat-compressed' => [
            '@use "sass:meta";@use "sass:map";@import "fw";@import "fw";.a{v:m-abs(-3);}',
            ['/fw.import.scss' => '@forward "sass:math" as m-* show m-abs,m-round;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
    ]);
});
