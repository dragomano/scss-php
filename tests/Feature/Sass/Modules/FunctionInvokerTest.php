<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Resolved function invocation', function () {
    it('preserves return values and closure context when calling a saved reference', function (
        string $source,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));

        expect($compiler->compileString($source))->toEqualCss(
            $style === Style::EXPANDED ? $expanded : $compressed,
        );
    })->with([
        'reference-calculation-result' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; @function value() { @return calc(1px + 2%); } .audit { value: meta.call(meta.get-function("value")); type: meta.type-of(meta.call(meta.get-function("value"))); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: calc(1px + 2%);
              type: calculation;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:calc(1px + 2%);type:calculation}
            CSS,
        ],
        'reference-color-result' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; @function value() { @return color.change(oklch(60% .2 30), $alpha: .5); } .audit { value: meta.call(meta.get-function("value")); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: oklch(60% 0.2 30deg / 0.5);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:oklch(60% .2 30deg/.5)}
            CSS,
        ],
        'reference-list-result' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; @function value() { @return list.slash(1, 2); } .audit { value: meta.inspect(meta.call(meta.get-function("value"))); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 1 / 2;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:1/2}
            CSS,
        ],
        'reference-nested-call-result' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; @function value($x) { @return calc($x + 2%); } $call: meta.get-function("call", $module: "meta"); .audit { value: meta.call($call, meta.get-function("value"), 1px); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: calc(1px + 2%);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:calc(1px + 2%)}
            CSS,
        ],
        'reference-named-ready-result' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; @function value($x, $label: default) { @return ($x, $label); } .audit { value: meta.inspect(meta.call(meta.get-function("value"), $label: named, $x: 3)); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 3, named;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:3,named}
            CSS,
        ],
        'reference-side-effect-once' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return $calls; } @function identity($x) { @return $x; } .audit { value: meta.call(meta.get-function("identity"), tick()); calls: $calls; }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 1;
              calls: 1;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:1;calls:1}
            CSS,
        ],
        'reference-caller-selector' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; @function selector() { @return &; } .host { value: meta.inspect(meta.call(meta.get-function("selector"))); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .host {
              value: (.host,);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host{value:(.host,)}
            CSS,
        ],
        'reference-live-default' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:color"; @use "sass:list"; $seed: 1; @function value($x: $seed) { @return $x; } $f: meta.get-function("value"); $seed: 7; .audit { value: meta.call($f); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 7;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:7}
            CSS,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
