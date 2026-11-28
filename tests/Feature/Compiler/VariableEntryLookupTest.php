<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Variable entry lookup', function () {
    it('preserves lookup and default behavior across compiler reuse', function (
        string $source,
        array $files,
        Style $style,
        string $expected,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style), loader: new MemoryLoader(
            $files,
            '/',
        ));

        expect($compiler->compileString($source))->toEqualCss($expected);
        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'variable-entries-default-null-expanded' => [
            ' $value:null; .a{$value:3 !default; a:$value;} .b{v:inspect($value);}',
            [],
            Style::EXPANDED,
            <<<'RESULT'
            .a {
              a: 3;
            }
            
            .b {
              v: null;
            }
            RESULT,
        ],
        'variable-entries-global-update-expanded' => [
            ' $some_value:1; @function read(){@return $some-value;} .a{a:read();} $some-value:2; .b{a:read();}',
            [],
            Style::EXPANDED,
            <<<'RESULT'
            .a {
              a: 1;
            }
            
            .b {
              a: 2;
            }
            RESULT,
        ],
        'variable-entries-closure-shadow-expanded' => [
            ' $value:2; @function read(){@return $value;} .a{$value:7;a:read();b:$value;}',
            [],
            Style::EXPANDED,
            <<<'RESULT'
            .a {
              a: 2;
              b: 7;
            }
            RESULT,
        ],
        'variable-entries-module-live-expanded' => [
            '@use "m"; m.$value:3; .a{v:m.read();}',
            ['/m.scss' => '$value:1; @function read(){@return $value;}'],
            Style::EXPANDED,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'variable-entries-forward-default-expanded' => [
            '@use "outer" with ($value:7); .a{v:outer.$value;}',
            ['/outer.scss' => '@forward "inner" with ($value:3 !default);', '/inner.scss' => '$value:1 !default;'],
            Style::EXPANDED,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'variable-entries-default-null-compressed' => [
            ' $value:null; .a{$value:3 !default; a:$value;} .b{v:inspect($value);}',
            [],
            Style::COMPRESSED,
            '.a{a:3}.b{v:null}',
        ],
        'variable-entries-global-update-compressed' => [
            ' $some_value:1; @function read(){@return $some-value;} .a{a:read();} $some-value:2; .b{a:read();}',
            [],
            Style::COMPRESSED,
            '.a{a:1}.b{a:2}',
        ],
        'variable-entries-closure-shadow-compressed' => [
            ' $value:2; @function read(){@return $value;} .a{$value:7;a:read();b:$value;}',
            [],
            Style::COMPRESSED,
            '.a{a:2;b:7}',
        ],
        'variable-entries-module-live-compressed' => [
            '@use "m"; m.$value:3; .a{v:m.read();}',
            ['/m.scss' => '$value:1; @function read(){@return $value;}'],
            Style::COMPRESSED,
            '.a{v:3}',
        ],
        'variable-entries-forward-default-compressed' => [
            '@use "outer" with ($value:7); .a{v:outer.$value;}',
            ['/outer.scss' => '@forward "inner" with ($value:3 !default);', '/inner.scss' => '$value:1 !default;'],
            Style::COMPRESSED,
            '.a{v:7}',
        ],
    ]);
});
