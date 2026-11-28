<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Tests\Support\MemoryLoader;

describe('Module resolution', function () {
    it(
        'keeps use and forward caching separate from import-only selection and CSS imports',
        function () {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_wrapper.scss'      => '@forward "theme";',
                '/_theme.scss'        => '$size: 2px !default; .module { size: $size; }',
                '/_theme.import.scss' => '$size: 9px; .legacy { size: $size; }',
            ]));

            $source = <<<'SCSS'
            @use "wrapper";
            @use "theme" as direct;
            @import "theme";
            @import 'print.css' screen;
            .result { forwarded: wrapper.$size; direct: direct.$size; imported: $size; }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            @import "print.css" screen;
            .module {
              size: 2px;
            }

            .legacy {
              size: 9px;
            }

            .result {
              forwarded: 2px;
              direct: 2px;
              imported: 9px;
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    );

    it('keeps module graph order across repeated runs and failed resolution', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/a/_entry.scss' => '@use "a/theme" as aTheme; .left { @extend .a; }',
            '/a/_theme.scss' => '.a { color: red; }',
            '/b/_entry.scss' => '@use "b/theme" as bTheme; .right { @extend .b; }',
            '/b/_theme.scss' => '.b { color: blue; }',
        ]));

        $source = '@use "a/entry" as left; @use "b/entry" as right;';

        $expected = /** @lang text */ <<<'CSS'
        .a, .left {
          color: red;
        }

        .b, .right {
          color: blue;
        }
        CSS;

        expect($compiler->compileString($source))->toEqualCss($expected)
            ->and(fn() => $compiler->compileString('@use "missing";'))->toThrow(
                ModuleResolutionException::class,
            )
            ->and($compiler->compileString($source))->toEqualCss($expected);
    });
});
