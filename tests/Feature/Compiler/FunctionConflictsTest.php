<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Function import and forward conflicts', function () {
    it('rejects ambiguous function imports and forwards with the correct priority', function (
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
        'function-conflicts-star-unused-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-star-call-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-before-args-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:same($missing);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-exists-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.function-exists("same");}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-get-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.get-function("same");}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-owned-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@function same($x){@return $x + 3;}.a{x:same(1);q:meta.call(meta.get-function("same"),1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 4;
              q: 4;
            }
            RESULT,
        ],
        'function-conflicts-forward-unused-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-forward-owned-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";@function same($x){@return $x + 3;}.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-import-then-star-expanded' => [
            '@use "sass:meta";@import "a";@use "b" as *;.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            CompilationSyntaxException::class,
            '@use rules must be written before any other rules.',
        ],
        'function-conflicts-star-then-import-expanded' => [
            '@use "sass:meta";@use "b" as *;@import "a";.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 2;
            }
            RESULT,
        ],
        'function-conflicts-star-then-import-other-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@import "own";.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 4;
            }
            RESULT,
        ],
        'function-conflicts-builtin-unused-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:1;}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-builtin-call-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:index(a b,b);}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-builtin-exists-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.function-exists("index");}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-builtin-get-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.get-function("index");}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-builtin-owned-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@function index($a,$b){@return 7;}.a{x:index(a b,b);}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 7;
            }
            RESULT,
        ],
        'function-conflicts-builtin-forward-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named index.',
        ],
        'function-conflicts-mixed-call-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-mixed-reverse-expanded' => [
            '@use "sass:meta";@use "b" as *;@use "a" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-mixed-before-args-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:abs($missing);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-mixed-forward-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named abs.',
        ],
        'function-conflicts-direct-builtin-expanded' => [
            '@use "sass:meta";@use "sass:math" as *;@use "b" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-direct-owned-expanded' => [
            '@use "sass:meta";@use "sass:math" as *;@use "b" as *;@function abs($x){@return $x - 2;}.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: -5;
            }
            RESULT,
        ],
        'function-conflicts-same-builtin-expanded' => [
            '@use "sass:meta";@use "sass:math" as *;@use "a" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 3;
            }
            RESULT,
        ],
        'function-conflicts-builtin-legacy-expanded' => [
            '@use "sass:meta";@use "b" as *;@import "a";.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 3;
            }
            RESULT,
        ],
        'function-conflicts-direct-two-builtins-expanded' => [
            '@use "sass:meta";@use "sass:list" as *;@use "sass:string" as *;.a{x:index(a b,b);}',
            [],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-same-user-star-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:same(1);}',
            ['/base.scss' => '@function same($x){@return $x + 1;}', '/a.scss' => '@forward "base";', '/b.scss' => '@forward "base";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 2;
            }
            RESULT,
        ],
        'function-conflicts-same-user-forward-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/base.scss' => '@function same($x){@return $x + 1;}', '/a.scss' => '@forward "base";', '/b.scss' => '@forward "base";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-same-builtin-forward-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@forward "sass:math" show abs;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-forward-hide-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b" hide same;.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-forward-prefix-expanded' => [
            '@use "sass:meta";@forward "a" as a-*;@forward "b" as b-*;.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-forward-mixed-private-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@function _same($x){@return $x;}', '/b.scss' => '@function _same($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-kind-separation-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '$same:1;@function same(){@return 1;}', '/b.scss' => '@mixin same{x:2;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 1;
            }
            RESULT,
        ],
        'function-conflicts-forward-query-expanded' => [
            '@use "sass:meta";@use "wrapper" as w;.a{x:meta.function-exists("same",$module:w);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@forward "a";@forward "b";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-direct-owned-query-expanded' => [
            '@use "sass:meta";@use "sass:list" as *;@use "sass:string" as *;@function index($a,$b){@return 7;}.a{x:meta.function-exists("index");}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: true;
            }
            RESULT,
        ],
        'function-conflicts-captured-unused-expanded' => [
            '@use "sass:meta";@import "wrapper";.a{x:value();}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@use "a" as *;@use "b" as *;@function value(){@return 7;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 7;
            }
            RESULT,
        ],
        'function-conflicts-captured-conflict-expanded' => [
            '@use "sass:meta";@import "wrapper";.a{x:value();}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@use "a" as *;@use "b" as *;@function value(){@return same(1);}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-forward-normalized-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@function some_name(){@return 1;}', '/b.scss' => '@function some-name(){@return 2;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named some-name.',
        ],
        'function-conflicts-forward-order-expanded' => [
            '@use "sass:meta";@forward "a";@forward "b";@error later;',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-owned-query-valid-expanded' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@function same($x){@return $x + 3;}
.a{x:meta.function-exists("same");}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: true;
            }
            RESULT,
        ],
        'function-conflicts-saved-before-conflict-valid-expanded' => [
            '@use "sass:meta";@use "wrapper" as w;.a{x:w.saved();}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@use "sass:meta";@use "a" as *;$f:meta.get-function("same");@use "b" as *;@function saved(){@return meta.call($f,1);}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 2;
            }
            RESULT,
        ],
        'function-conflicts-direct-star-isolation-expanded' => [
            '@use "sass:list" as *;@use "sass:string" as *;@use "other";.a{x:other.value();}',
            ['/other.scss' => '@function value(){@return index(a b,b);}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: 2;
            }
            RESULT,
        ],
        'function-conflicts-direct-query-isolation-expanded' => [
            '@use "sass:math" as *;@use "other";.a{x:other.has();}',
            ['/other.scss' => '@use "sass:meta";@function has(){@return meta.function-exists("div");}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              x: false;
            }
            RESULT,
        ],
        'function-conflicts-star-unused-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-star-call-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-before-args-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:same($missing);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-exists-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.function-exists("same");}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-get-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.get-function("same");}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-star-owned-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@function same($x){@return $x + 3;}.a{x:same(1);q:meta.call(meta.get-function("same"),1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            null,
            '.a{x:4;q:4}',
        ],
        'function-conflicts-forward-unused-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-forward-owned-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";@function same($x){@return $x + 3;}.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-import-then-star-compressed' => [
            '@use "sass:meta";@import "a";@use "b" as *;.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            CompilationSyntaxException::class,
            '@use rules must be written before any other rules.',
        ],
        'function-conflicts-star-then-import-compressed' => [
            '@use "sass:meta";@use "b" as *;@import "a";.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            null,
            '.a{x:2}',
        ],
        'function-conflicts-star-then-import-other-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@import "own";.a{x:same(1);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/own.scss' => '@function same($x){@return $x + 3;}'],
            Style::COMPRESSED,
            null,
            '.a{x:4}',
        ],
        'function-conflicts-builtin-unused-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:1;}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-builtin-call-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:index(a b,b);}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-builtin-exists-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.function-exists("index");}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-builtin-get-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:meta.get-function("index");}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-builtin-owned-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@function index($a,$b){@return 7;}.a{x:index(a b,b);}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::COMPRESSED,
            null,
            '.a{x:7}',
        ],
        'function-conflicts-builtin-forward-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@forward "sass:list" show index;', '/b.scss' => '@forward "sass:string" show index;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named index.',
        ],
        'function-conflicts-mixed-call-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-mixed-reverse-compressed' => [
            '@use "sass:meta";@use "b" as *;@use "a" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-mixed-before-args-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:abs($missing);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-mixed-forward-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named abs.',
        ],
        'function-conflicts-direct-builtin-compressed' => [
            '@use "sass:meta";@use "sass:math" as *;@use "b" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'abs\' is available from multiple global modules.',
        ],
        'function-conflicts-direct-owned-compressed' => [
            '@use "sass:meta";@use "sass:math" as *;@use "b" as *;@function abs($x){@return $x - 2;}.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{x:-5}',
        ],
        'function-conflicts-same-builtin-compressed' => [
            '@use "sass:meta";@use "sass:math" as *;@use "a" as *;.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{x:3}',
        ],
        'function-conflicts-builtin-legacy-compressed' => [
            '@use "sass:meta";@use "b" as *;@import "a";.a{x:abs(-3);}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@function abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{x:3}',
        ],
        'function-conflicts-direct-two-builtins-compressed' => [
            '@use "sass:meta";@use "sass:list" as *;@use "sass:string" as *;.a{x:index(a b,b);}',
            [],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'index\' is available from multiple global modules.',
        ],
        'function-conflicts-same-user-star-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;.a{x:same(1);}',
            ['/base.scss' => '@function same($x){@return $x + 1;}', '/a.scss' => '@forward "base";', '/b.scss' => '@forward "base";'],
            Style::COMPRESSED,
            null,
            '.a{x:2}',
        ],
        'function-conflicts-same-user-forward-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/base.scss' => '@function same($x){@return $x + 1;}', '/a.scss' => '@forward "base";', '/b.scss' => '@forward "base";'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-same-builtin-forward-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@forward "sass:math" show abs;', '/b.scss' => '@forward "sass:math" show abs;'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-forward-hide-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b" hide same;.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-forward-prefix-compressed' => [
            '@use "sass:meta";@forward "a" as a-*;@forward "b" as b-*;.a{x:1;}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-forward-mixed-private-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@function _same($x){@return $x;}', '/b.scss' => '@function _same($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-kind-separation-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '$same:1;@function same(){@return 1;}', '/b.scss' => '@mixin same{x:2;}'],
            Style::COMPRESSED,
            null,
            '.a{x:1}',
        ],
        'function-conflicts-forward-query-compressed' => [
            '@use "sass:meta";@use "wrapper" as w;.a{x:meta.function-exists("same",$module:w);}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@forward "a";@forward "b";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-direct-owned-query-compressed' => [
            '@use "sass:meta";@use "sass:list" as *;@use "sass:string" as *;@function index($a,$b){@return 7;}.a{x:meta.function-exists("index");}',
            [],
            Style::COMPRESSED,
            null,
            '.a{x:true}',
        ],
        'function-conflicts-captured-unused-compressed' => [
            '@use "sass:meta";@import "wrapper";.a{x:value();}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@use "a" as *;@use "b" as *;@function value(){@return 7;}'],
            Style::COMPRESSED,
            null,
            '.a{x:7}',
        ],
        'function-conflicts-captured-conflict-compressed' => [
            '@use "sass:meta";@import "wrapper";.a{x:value();}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@use "a" as *;@use "b" as *;@function value(){@return same(1);}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Function \'same\' is available from multiple global modules.',
        ],
        'function-conflicts-forward-normalized-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";.a{x:1;}',
            ['/a.scss' => '@function some_name(){@return 1;}', '/b.scss' => '@function some-name(){@return 2;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named some-name.',
        ],
        'function-conflicts-forward-order-compressed' => [
            '@use "sass:meta";@forward "a";@forward "b";@error later;',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a function named same.',
        ],
        'function-conflicts-owned-query-valid-compressed' => [
            '@use "sass:meta";@use "a" as *;@use "b" as *;@function same($x){@return $x + 3;}
.a{x:meta.function-exists("same");}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}'],
            Style::COMPRESSED,
            null,
            '.a{x:true}',
        ],
        'function-conflicts-saved-before-conflict-valid-compressed' => [
            '@use "sass:meta";@use "wrapper" as w;.a{x:w.saved();}',
            ['/a.scss' => '@function same($x){@return $x + 1;}', '/b.scss' => '@function same($x){@return $x + 2;}', '/wrapper.scss' => '@use "sass:meta";@use "a" as *;$f:meta.get-function("same");@use "b" as *;@function saved(){@return meta.call($f,1);}'],
            Style::COMPRESSED,
            null,
            '.a{x:2}',
        ],
        'function-conflicts-direct-star-isolation-compressed' => [
            '@use "sass:list" as *;@use "sass:string" as *;@use "other";.a{x:other.value();}',
            ['/other.scss' => '@function value(){@return index(a b,b);}'],
            Style::COMPRESSED,
            null,
            '.a{x:2}',
        ],
        'function-conflicts-direct-query-isolation-compressed' => [
            '@use "sass:math" as *;@use "other";.a{x:other.has();}',
            ['/other.scss' => '@use "sass:meta";@function has(){@return meta.function-exists("div");}'],
            Style::COMPRESSED,
            null,
            '.a{x:false}',
        ],
    ]);
});
