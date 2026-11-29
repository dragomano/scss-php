<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Tests\Support\MemoryLoader;

describe('Configurable module variables', function () {
    it(
        'preserves configured declarations across successful runs and rejected configurations',
        function (string $source, string $expected) {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_base.scss'          => '$line_height: 2px !default; $fixed: 7px; .base { size: $line_height; }',
                '/_api.scss'           => '@forward "base" as theme-*;',
                '/_legacy.scss'        => '$ordinary: 99px !default;',
                '/_legacy.import.scss' => '$import_gap: 3px !default;',
                '/_entry.scss'         => '@import "legacy"; .legacy { size: $import_gap; }',
                '/_indented.sass'      => <<<'SASS'
                $line_height: 2px !default
                .indented
                  size: $line_height
                SASS,
            ]));

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected)
                ->and(
                    fn() => $compiler->compileString('@use "api" with ($missing: $undefined);'),
                )
                ->toThrow(
                    ModuleResolutionException::class,
                    "This variable isn't declared with !default in the target stylesheet, so it can't be configured: \$missing (in module '/_api.scss').",
                )
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'forwarded prefix and normalized name' => [
            '@use "api" with ($theme-line-height: 5px); .result { size: api.$theme-line_height; }',
            /** @lang text */ <<<'CSS'
            .base {
              size: 5px;
            }

            .result {
              size: 5px;
            }
            CSS,
        ],
        'import-only default' => [
            '@use "entry" with ($import-gap: 8px); .result { size: entry.$import_gap; }',
            /** @lang text */ <<<'CSS'
            .legacy {
              size: 8px;
            }

            .result {
              size: 8px;
            }
            CSS,
        ],
        'indented sass default' => [
            '@use "indented" with ($line-height: 4px); .result { size: indented.$line_height; }',
            /** @lang text */ <<<'CSS'
            .indented {
              size: 4px;
            }

            .result {
              size: 4px;
            }
            CSS,
        ],
    ]);
});
