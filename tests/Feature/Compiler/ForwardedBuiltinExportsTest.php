<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Forwarded builtin exports', function () {
    it('shares filtered forwarded functions across calls and introspection', function (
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
        'forwarded-exports-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{yes:meta.function-exists("m-abs",$module:f);no:meta.function-exists("m-ceil",$module:f);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
            }
            RESULT,
        ],
        'forwarded-exports-show-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-exports-show-hidden-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-ceil($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.m-ceil',
        ],
        'forwarded-exports-hide-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* hide m-ceil;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-exports-hide-hidden-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-ceil($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-* hide m-ceil;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.m-ceil',
        ],
        'forwarded-exports-list-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "m-abs", "m-round";
            }
            RESULT,
        ],
        'forwarded-exports-get-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("m-abs",$module:f),-4);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'forwarded-exports-get-hidden-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.get-function("m-ceil",$module:f);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'m-ceil\' in module \'f\'.',
        ],
        'forwarded-exports-list-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(map.get(meta.module-functions(f),"m-abs"),-4);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'forwarded-exports-identity-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;$a:meta.get-function("m-abs",$module:f);$b:map.get(meta.module-functions(f),"m-abs");.a{v:$a==$b;}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'forwarded-exports-normalized-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{exists:meta.function-exists("my-mod-is_unitless",$module:f);v:f.my-mod-is_unitless(3);}',
            ['/fw.scss' => '@forward "sass:math" as my_mod-* show my-mod-is-unitless;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              exists: true;
              v: true;
            }
            RESULT,
        ],
        'forwarded-exports-owned-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);q:meta.call(meta.get-function("m-abs",$module:f),-3);keys:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@function m-abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: -4;
              q: -4;
              keys: "m-abs";
            }
            RESULT,
        ],
        'forwarded-exports-multiple-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:map.keys(meta.module-functions(f));s:f.s-to-upper-case("abc");m:f.m-abs(-2);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "m-abs", "s-to-upper-case";
              s: "ABC";
              m: 2;
            }
            RESULT,
        ],
        'forwarded-exports-private-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f._m-abs($missing);}',
            ['/fw.scss' => '@forward "sass:math" as _m-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f._m-abs',
        ],
        'forwarded-exports-canonical-alias-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("m-abs",$module:f),-4);}',
            ['/fw.scss' => '@use "sass:string" as math;@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'forwarded-exports-without-prefix-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("abs",$module:f),-4);keys:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" show abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
              keys: "abs";
            }
            RESULT,
        ],
        'forwarded-exports-chain-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.t-m-abs(-3);}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-exports-chain-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{yes:meta.function-exists("t-m-abs",$module:f);no:meta.function-exists("t-m-round",$module:f);}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
            }
            RESULT,
        ],
        'forwarded-exports-chain-list-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "t-m-abs";
            }
            RESULT,
        ],
        'forwarded-exports-chain-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("t-m-abs",$module:f),-3);}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-exports-chain-inner-hidden-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.t-m-ceil($missing);}',
            ['/fw.scss' => '@forward "base" as t-*;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.t-m-ceil',
        ],
        'forwarded-exports-chain-outer-hidden-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.t-m-round($missing);}',
            ['/fw.scss' => '@forward "base" as t-* hide t-m-round;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.t-m-round',
        ],
        'forwarded-exports-chain-no-prefix-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "base";', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-exports-three-hops-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.z-t-m-abs(-3);q:meta.call(map.get(meta.module-functions(f),"z-t-m-abs"),-4);}',
            ['/fw.scss' => '@forward "middle" as z-*;', '/middle.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* hide m-ceil;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              q: 4;
            }
            RESULT,
        ],
        'forwarded-exports-imported-shadow-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);q:meta.call(meta.get-function("m-abs",$module:f),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@use "other" as *;', '/other.scss' => '@function m-abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              q: 3;
            }
            RESULT,
        ],
        'forwarded-exports-module-handle-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;$m:meta.get-module(f);.a{v:meta.call(meta.get-function("m-abs",$module:$m),-4);yes:meta.function-exists("m-abs",$module:$m);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
              yes: true;
            }
            RESULT,
        ],
        'forwarded-exports-show-variable-only-inspect-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.inspect(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
        ],
        'forwarded-exports-same-spelling-kinds-inspect-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.same(-3);vars:meta.inspect(meta.module-variables(f));}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@function same($x){@return m-abs($x);}$same:2;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: m-abs(-3);
              vars: ("same": 2);
            }
            RESULT,
        ],
        'forwarded-exports-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{yes:meta.function-exists("m-abs",$module:f);no:meta.function-exists("m-ceil",$module:f);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false}',
        ],
        'forwarded-exports-show-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-exports-show-hidden-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-ceil($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.m-ceil',
        ],
        'forwarded-exports-hide-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* hide m-ceil;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-exports-hide-hidden-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-ceil($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-* hide m-ceil;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.m-ceil',
        ],
        'forwarded-exports-list-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            null,
            '.a{v:"m-abs","m-round"}',
        ],
        'forwarded-exports-get-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("m-abs",$module:f),-4);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'forwarded-exports-get-hidden-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.get-function("m-ceil",$module:f);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'m-ceil\' in module \'f\'.',
        ],
        'forwarded-exports-list-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(map.get(meta.module-functions(f),"m-abs"),-4);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'forwarded-exports-identity-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;$a:meta.get-function("m-abs",$module:f);$b:map.get(meta.module-functions(f),"m-abs");.a{v:$a==$b;}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'forwarded-exports-normalized-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{exists:meta.function-exists("my-mod-is_unitless",$module:f);v:f.my-mod-is_unitless(3);}',
            ['/fw.scss' => '@forward "sass:math" as my_mod-* show my-mod-is-unitless;'],
            Style::COMPRESSED,
            null,
            '.a{exists:true;v:true}',
        ],
        'forwarded-exports-owned-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);q:meta.call(meta.get-function("m-abs",$module:f),-3);keys:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@function m-abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{v:-4;q:-4;keys:"m-abs"}',
        ],
        'forwarded-exports-multiple-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:map.keys(meta.module-functions(f));s:f.s-to-upper-case("abc");m:f.m-abs(-2);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@forward "sass:string" as s-* show s-to-upper-case;'],
            Style::COMPRESSED,
            null,
            '.a{v:"m-abs","s-to-upper-case";s:"ABC";m:2}',
        ],
        'forwarded-exports-private-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f._m-abs($missing);}',
            ['/fw.scss' => '@forward "sass:math" as _m-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f._m-abs',
        ],
        'forwarded-exports-canonical-alias-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("m-abs",$module:f),-4);}',
            ['/fw.scss' => '@use "sass:string" as math;@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'forwarded-exports-without-prefix-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("abs",$module:f),-4);keys:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" show abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:4;keys:"abs"}',
        ],
        'forwarded-exports-chain-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.t-m-abs(-3);}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-exports-chain-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{yes:meta.function-exists("t-m-abs",$module:f);no:meta.function-exists("t-m-round",$module:f);}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false}',
        ],
        'forwarded-exports-chain-list-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:map.keys(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            null,
            '.a{v:"t-m-abs"}',
        ],
        'forwarded-exports-chain-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.call(meta.get-function("t-m-abs",$module:f),-3);}',
            ['/fw.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-exports-chain-inner-hidden-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.t-m-ceil($missing);}',
            ['/fw.scss' => '@forward "base" as t-*;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.t-m-ceil',
        ],
        'forwarded-exports-chain-outer-hidden-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.t-m-round($missing);}',
            ['/fw.scss' => '@forward "base" as t-* hide t-m-round;', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.t-m-round',
        ],
        'forwarded-exports-chain-no-prefix-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "base";', '/base.scss' => '@forward "sass:math" as m-* show m-abs,m-round;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-exports-three-hops-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.z-t-m-abs(-3);q:meta.call(map.get(meta.module-functions(f),"z-t-m-abs"),-4);}',
            ['/fw.scss' => '@forward "middle" as z-*;', '/middle.scss' => '@forward "base" as t-* show t-m-abs;', '/base.scss' => '@forward "sass:math" as m-* hide m-ceil;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;q:4}',
        ],
        'forwarded-exports-imported-shadow-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:f.m-abs(-3);q:meta.call(meta.get-function("m-abs",$module:f),-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;@use "other" as *;', '/other.scss' => '@function m-abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{v:3;q:3}',
        ],
        'forwarded-exports-module-handle-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;$m:meta.get-module(f);.a{v:meta.call(meta.get-function("m-abs",$module:$m),-4);yes:meta.function-exists("m-abs",$module:$m);}',
            ['/fw.scss' => '@forward "sass:math" as m-* show m-abs;'],
            Style::COMPRESSED,
            null,
            '.a{v:4;yes:true}',
        ],
        'forwarded-exports-show-variable-only-inspect-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "fw" as f;.a{v:meta.inspect(meta.module-functions(f));}',
            ['/fw.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{v:()}',
        ],
    ]);
});
