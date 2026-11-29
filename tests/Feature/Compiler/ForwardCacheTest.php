<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Tests\Support\MemoryLoader;

describe('Forward module cache', function () {
    it(
        'separates configurations whose CSS text is identical but whose Sass types differ',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_tokens.scss' => '@use "sass:meta"; $value: null !default; $type: meta.type-of($value);',
                '/_number.scss' => '@forward "tokens" with ($value: 1px);',
                '/_string.scss' => '@use "sass:string"; @forward "tokens" with ($value: string.unquote("1px"));',
            ]));

            $source = '@use "number"; @use "string"; .result { a: number.$type; b: string.$type; }';

            $expected = /** @lang text */ <<<'CSS'
            .result {
              a: number;
              b: string;
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'reuses configured modules through unconfigured forwards and repeated use across runs',
        function (string $configured) {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_tokens.scss' => '$gap: 2px !default; $ratio: 1 !default; .tokens { gap: $gap; ratio: $ratio; }',
                '/_first.scss'  => '@forward "tokens" with ($gap: 3px, $ratio: 2);',
                '/_second.scss' => '@forward "tokens" with ($ratio: 2, $gap: 3px);',
                '/_plain.scss'  => '@forward "tokens";',
                '/_broken.scss' => '@forward "tokens" with ($gap: $missing);',
            ]));

            $source = '@use "' . $configured . '" as config; @use "plain"; @use "' . $configured . '" as again;'
                . ' .result { a: config.$gap; b: plain.$gap; c: again.$gap; }';

            $expected = /** @lang text */ <<<'CSS'
            .tokens {
              gap: 3px;
              ratio: 2;
            }

            .result {
              a: 3px;
              b: 3px;
              c: 3px;
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected)
                ->and(fn() => $compiler->compileString('@use "broken";'))
                ->toThrow(UndefinedSymbolException::class, 'Undefined variable: $missing')
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with(['first', 'second']);
});
