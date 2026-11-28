<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Tests\Support\MemoryLoader;

describe('Module exports', function () {
    it(
        'preserves visibility, forwarded closures and rebased import closures across runs and failures',
        function (string $source, string $expected) {
            $base = <<<'SCSS'
            $size: 2px !default;
            $hidden: 99px;
            @function measure($multiplier: 1) { @return $size * $multiplier; }
            @function omit() { @return 99px; }
            @mixin draw($extra: 0px) { width: $size + $extra; @content; }
            SCSS;

            $compiler = new Compiler(loader: new MemoryLoader([
                '/_base.scss'     => $base,
                '/_api.scss'      => '@forward "base" as brand-* show $brand-size, brand-measure, brand-draw;',
                '/_filtered.scss' => '@forward "base" hide $hidden, omit;',
            ]));

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected)
                ->and(
                    fn() => $compiler->compileString(
                        '@use "api"; .invalid { value: api.$brand-hidden; }',
                    ),
                )
                ->toThrow(
                    UndefinedSymbolException::class,
                    "Undefined variable \$brand-hidden in module 'api'.",
                )
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'prefixed show and original closures' => [
            <<<'SCSS'
            @use "sass:meta";
            @use "api";
            .before { variable: api.$brand-size; }
            api.$brand-size: 5px;
            .test {
              function: api.brand-measure(2);
              missing: meta.function-exists("brand-omit", $module: "api");
              @include api.brand-draw(1px) { content: forwarded; }
            }
            SCSS,
            /** @lang text */ <<<'CSS'
            .before {
              variable: 2px;
            }

            .test {
              function: 10px;
              missing: false;
              width: 6px;
              content: forwarded;
            }
            CSS,
        ],
        'hide and original closures' => [
            <<<'SCSS'
            @use "sass:meta";
            @use "filtered";
            .before { variable: filtered.$size; }
            filtered.$size: 6px;
            .test {
              function: filtered.measure(2);
              missing: meta.function-exists("omit", $module: "filtered");
              @include filtered.draw(1px) { content: hidden; }
            }
            SCSS,
            /** @lang text */ <<<'CSS'
            .before {
              variable: 2px;
            }

            .test {
              function: 12px;
              missing: false;
              width: 7px;
              content: hidden;
            }
            CSS,
        ],
        'import and caller closures' => [
            <<<'SCSS'
            @import "base";
            $size: 7px;
            .test {
              variable: $size;
              function: measure(2);
              @include draw(1px) { content: imported; }
            }
            SCSS,
            /** @lang text */ <<<'CSS'
            .test {
              variable: 7px;
              function: 14px;
              width: 8px;
              content: imported;
            }
            CSS,
        ],
    ]);
});
