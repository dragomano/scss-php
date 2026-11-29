<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\ArrayLogger;
use Tests\Support\MemoryLoader;

describe('Sass value migration boundaries', function () {
    it('preserves values through calls storage output and compilation recovery', function (
        string $source,
        string $expanded,
        string $compressed,
        array $expectedDebug,
        array $files,
        Style $style,
    ) {
        $logger = new ArrayLogger();
        $compiler = new Compiler(
            new CompilerOptions(
                style: $style,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
                verboseLogging: true,
            ),
            loader: new MemoryLoader($files, '/'),
            logger: $logger,
        );

        for ($run = 0; $run < 2; $run++) {
            $logger->records = [];

            expect($compiler->compileString($source))->toEqualCss(
                $style === Style::EXPANDED ? $expanded : $compressed,
            );

            $debug = [];

            foreach ($logger->records as $record) {
                if ($record['level'] === 'debug') {
                    $debug[] = $record['message'];
                }
            }

            expect($debug)->toBe($expectedDebug)
                ->and(fn() => $compiler->compileString('@error "migration reset";'))->toThrow(
                    SassErrorException::class,
                );
        }
    })->with([
        'all-semantic-families' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @function keep($value) { @return $value; }
            @function pack($args...) { $read: meta.keywords($args); @return $args; }
            @function callback() { @return 1; }
            @mixin marker {}
            $args: pack(1, "x", $tone: red);
            .types {
              boolean: meta.type-of(keep(false));
              null: meta.type-of(keep(null));
              number: meta.type-of(keep(2px));
              string: meta.type-of(keep("a b"));
              list: meta.type-of(keep([1, 2]));
              map: meta.type-of(keep((key: value)));
              color: meta.type-of(keep(rgb(1, 2, 3)));
              calculation: meta.type-of(keep(calc(1px + var(--amount))));
              function: meta.type-of(keep(meta.get-function("callback")));
              mixin: meta.type-of(keep(meta.get-mixin("marker")));
              module: meta.type-of(keep(meta.get-module("math")));
              arglist: meta.type-of(keep($args));
              keyword: map.get(meta.keywords($args), tone);
            }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .types {
              boolean: bool;
              null: null;
              number: number;
              string: string;
              list: list;
              map: map;
              color: color;
              calculation: calculation;
              function: function;
              mixin: mixin;
              module: module;
              arglist: arglist;
              keyword: red;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .types{boolean:bool;null:null;number:number;string:string;list:list;map:map;color:color;calculation:calculation;function:function;mixin:mixin;module:module;arglist:arglist;keyword:#f00}
            CSS,
            [],
            [],
        ],
        'nested-collections-and-units' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @function keep($value) { @return $value; }
            $original: keep((label: "a b", nested: (3px, null, [x, y]), ratio: math.div(12px, 3)));
            $changed: map.merge($original, (label: "updated"));
            .graph {
              original: map.get($original, label);
              changed: map.get($changed, label);
              first: list.nth(map.get($original, nested), 1);
              null-kind: meta.type-of(list.nth(map.get($original, nested), 2));
              brackets: list.is-bracketed(list.nth(map.get($original, nested), 3));
              ratio: map.get($original, ratio);
              unit: math.unit(map.get($original, ratio));
              @each $key, $value in $changed { #{$key}-kind: meta.type-of($value); }
            }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .graph {
              original: "a b";
              changed: "updated";
              first: 3px;
              null-kind: null;
              brackets: true;
              ratio: 4px;
              unit: "px";
              label-kind: string;
              nested-kind: list;
              ratio-kind: number;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .graph{original:"a b";changed:"updated";first:3px;null-kind:null;brackets:true;ratio:4px;unit:"px";label-kind:string;nested-kind:list;ratio-kind:number}
            CSS,
            [],
            [],
        ],
        'lazy-calls-and-default-closure' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            $count: 0;
            $seed: 1;
            @function touched($value: $seed) { $count: $count + 1 !global; @return $value; }
            $saved: meta.get-function("touched");
            $seed: 7;
            .lazy { left: false and touched(); right: true or touched(); before: $count; call: meta.call($saved); after: $count; }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .lazy {
              left: false;
              right: true;
              before: 0;
              call: 7;
              after: 1;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .lazy{left:false;right:true;before:0;call:7;after:1}
            CSS,
            [],
            [],
        ],
        'css-calculation-and-interpolation' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @function keep($value) { @return $value; }
            $size: 3px;
            $calculation: keep(calc($size + var(--amount)));
            $css: keep(custom(1 + 2, "x y", var(--token)));
            .css { calculation: $calculation; kind: meta.type-of($calculation); name: meta.calc-name($calculation); value: $css; custom-#{$size}: #{$size}; }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .css {
              calculation: calc(3px + var(--amount));
              kind: calculation;
              name: "calc";
              value: custom(3, "x y", var(--token));
              custom-3px: 3px;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .css{calculation:calc(3px + var(--amount));kind:calculation;name:"calc";value:custom(3,"x y",var(--token));custom-3px:3px}
            CSS,
            [],
            [],
        ],
        'module-configuration-and-live-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @use "settings" as one with ($settings: (step: 2px, label: "abc"));
            @use "settings" as two;
            $saved: meta.get-function("step", $module: "one");
            $snapshot: meta.module-variables("one");
            .module { @include two.update(3px); before: map.get($snapshot, "base"); after: map.get(meta.module-variables("one"), "base"); result: meta.call($saved); label: map.get(one.$settings, label); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .module {
              before: 1px;
              after: 3px;
              result: 5px;
              label: "abc";
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .module{before:1px;after:3px;result:5px;label:"abc"}
            CSS,
            [],
            ['/_settings.scss' => '@use "sass:map";
$settings: () !default;
$base: 1px;
@function step($offset: $base) { @return map.get($settings, step) + $offset; }
@mixin update($next) { $base: $next !global; }
'],
        ],
        'forwarded-config-and-export-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @use "facade" with ($settings: (step: 2px));
            $saved: map.get(meta.module-functions("facade"), "step");
            .forward { result: meta.call($saved); kind: meta.type-of(map.get(meta.module-variables("facade"), "settings")); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .forward {
              result: 2px;
              kind: map;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .forward{result:2px;kind:map}
            CSS,
            [],
            ['/_facade.scss' => '@forward "settings";', '/_settings.scss' => '@use "sass:map";
$settings: () !default;
@function step() { @return map.get($settings, step); }
'],
        ],
        'content-caller-scope-and-rest-values' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            $caller: before;
            @mixin shell($args...) { $read: meta.keywords($args); @content(list.nth($args, 1)); }
            .content { @include shell(3px, $tone: red) using ($value) { $caller: after !global; value: $value; keyword-type: meta.type-of($value); } caller: $caller; }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .content {
              value: 3px;
              keyword-type: number;
              caller: after;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .content{value:3px;keyword-type:number;caller:after}
            CSS,
            [],
            [],
        ],
        'diagnostic-ready-types' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @function keep($value) { @return $value; }
            $data: keep((value: ["a b", null]));
            @debug meta.type-of($data);
            @debug meta.type-of(list.nth(map.get($data, value), 2));
            .diagnostic { value: list.nth(map.get($data, value), 1); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .diagnostic {
              value: "a b";
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .diagnostic{value:"a b"}
            CSS,
            ['map', 'null'],
            [],
        ],
        'legacy-math-hypot-overflow' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            .math { value: math.hypot(1e200, 1e200); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .math {
              value: calc(infinity);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .math{value:calc(infinity)}
            CSS,
            [],
            [],
        ],
        'legacy-math-extreme-nan' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            .math { value: math.max(1, calc(NaN)); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .math {
              value: 1;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .math{value:1}
            CSS,
            [],
            [],
        ],
        'native-color-unquoted-space' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:color";
            @function tint($value) { @return color.change($value, $alpha: 0.5); }
            $data: (color: tint(rgb(1, 2, 3)));
            .color { space: color.space(map.get($data, color)); red: color.channel(map.get($data, color), "red", $space: rgb); alpha: color.channel(map.get($data, color), "alpha"); value: map.get($data, color); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .color {
              space: rgb;
              red: 1;
              alpha: 0.5;
              value: rgba(1, 2, 3, 0.5);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .color{space:rgb;red:1;alpha:.5;value:#01020380}
            CSS,
            [],
            [],
        ],
    ])->with([
        'expanded'   => [Style::EXPANDED],
        'compressed' => [Style::COMPRESSED],
    ]);
});
