<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Tests\Support\MemoryLoader;

describe('Forward configuration', function () {
    it(
        'preserves configured defaults, prefixed values and import variables across runs and failures',
        function (string $source, string $gap, string $ratio) {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_tokens.scss'   => '$gap: 2px !default; $ratio: 1 !default; .tokens { gap: $gap; ratio: $ratio; }',
                '/_defaults.scss' => '@forward "tokens" with ($gap: 6px !default, $ratio: (12px / 3));',
                '/_prefixed.scss' => '@forward "tokens" as brand-*;',
                '/_broken.scss'   => '@forward "tokens" with ($gap: $missing);',
            ]));

            $expected = /** @lang text */ <<<CSS
            .tokens {
              gap: $gap;
              ratio: $ratio;
            }

            .result {
              gap: $gap;
              ratio: $ratio;
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected)
                ->and(fn() => $compiler->compileString('@use "broken";'))->toThrow(
                    UndefinedSymbolException::class,
                    'Undefined variable: $missing',
                )
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'configured default and slash expression' => [
            '@use "defaults" as lib with ($gap: 10px); .result { gap: lib.$gap; ratio: lib.$ratio; }',
            '10px',
            '4px',
        ],
        'prefixed incoming configuration' => [
            '@use "prefixed" as lib with ($brand-gap: 12px); .result { gap: lib.$brand-gap; ratio: lib.$brand-ratio; }',
            '12px',
            '1',
        ],
        'prefixed import variables' => [
            '$brand-gap: 8px; @import "prefixed"; .result { gap: $brand-gap; ratio: $brand-ratio; }',
            '8px',
            '1',
        ],
    ]);
});
