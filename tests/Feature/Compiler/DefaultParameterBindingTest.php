<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Default parameter evaluation', function () {
    it('preserves default results and compiler reuse', function (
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
        'default-binding-false-expanded' => [
            '@use "sass:meta"; @function read($value:false){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'default-binding-false-compressed' => [
            '@use "sass:meta"; @function read($value:false){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'default-binding-null-expanded' => [
            '@use "sass:meta"; @function read($value:null){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: null;
            }
            RESULT,
        ],
        'default-binding-null-compressed' => [
            '@use "sass:meta"; @function read($value:null){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:null}',
        ],
        'default-binding-zero-expanded' => [
            '@use "sass:meta"; @function read($value:0){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0;
            }
            RESULT,
        ],
        'default-binding-zero-compressed' => [
            '@use "sass:meta"; @function read($value:0){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:0}',
        ],
        'default-binding-empty-expanded' => [
            '@use "sass:meta"; @function read($value:""){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "";
            }
            RESULT,
        ],
        'default-binding-empty-compressed' => [
            '@use "sass:meta"; @function read($value:""){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:""}',
        ],
        'default-binding-list-expanded' => [
            '@use "sass:meta"; @function read($value:[a,b]){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: [a, b];
            }
            RESULT,
        ],
        'default-binding-map-expanded' => [
            '@use "sass:meta"; @function read($value:(a:1)){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: (a: 1);
            }
            RESULT,
        ],
        'default-binding-calculation-expanded' => [
            '@use "sass:meta"; @function read($value:calc(100% - 2px)){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: calc(100% - 2px);
            }
            RESULT,
        ],
        'default-binding-calculation-compressed' => [
            '@use "sass:meta"; @function read($value:calc(100% - 2px)){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:calc(100% - 2px)}',
        ],
        'default-binding-slash-expanded' => [
            '@use "sass:meta"; @function read($value:1/2){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0.5;
            }
            RESULT,
        ],
        'default-binding-slash-compressed' => [
            '@use "sass:meta"; @function read($value:1/2){@return $value;} .a{v:meta.inspect(read());}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:0.5}',
        ],
        'default-binding-function-order-expanded' => [
            '@function read($first:1,$second:$first + 2){@return $second;} .a{v:read();named:read($first:4);}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              named: 6;
            }
            RESULT,
        ],
        'default-binding-function-order-compressed' => [
            '@function read($first:1,$second:$first + 2){@return $second;} .a{v:read();named:read($first:4);}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:3;named:6}',
        ],
        'default-binding-mixin-order-expanded' => [
            '@mixin emit($first:1,$second:$first + 2){v:$second;} .a{@include emit;@include emit($first:4);}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              v: 6;
            }
            RESULT,
        ],
        'default-binding-content-order-expanded' => [
            '@mixin emit{@content;} .a{@include emit using($first:1,$second:$first + 2){v:$second;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'default-binding-content-order-compressed' => [
            '@mixin emit{@content;} .a{@include emit using($first:1,$second:$first + 2){v:$second;}}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'default-binding-saved-function-expanded' => [
            '@use "sass:meta"; @function read($value:7){@return $value;} $fn:meta.get-function(read); .a{v:meta.call($fn);}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'default-binding-saved-function-compressed' => [
            '@use "sass:meta"; @function read($value:7){@return $value;} $fn:meta.get-function(read); .a{v:meta.call($fn);}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'default-binding-lexical-expanded' => [
            ' $value:7; @function read($first:$value,$second:$first + 1){@return $second;} .a{$value:20;v:read();}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 8;
            }
            RESULT,
        ],
        'default-binding-lexical-compressed' => [
            ' $value:7; @function read($first:$value,$second:$first + 1){@return $second;} .a{$value:20;v:read();}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:8}',
        ],
        'default-binding-canonical-name-expanded' => [
            '@function read($first_value:1,$second:$first_value + 1){@return $second;} .a{v:read();named:read($first-value:4);}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
              named: 5;
            }
            RESULT,
        ],
        'default-binding-canonical-name-compressed' => [
            '@function read($first_value:1,$second:$first_value + 1){@return $second;} .a{v:read();named:read($first-value:4);}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:2;named:5}',
        ],
        'default-binding-supplied-falsy-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 7;} @function read($value:next()){@return $value;} .a{a:meta.inspect(read(null));b:read(false);c:read(0);d:meta.inspect(read(""));count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              a: null;
              b: false;
              c: 0;
              d: "";
              count: 0;
            }
            RESULT,
        ],
        'default-binding-supplied-falsy-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 7;} @function read($value:next()){@return $value;} .a{a:meta.inspect(read(null));b:read(false);c:read(0);d:meta.inspect(read(""));count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{a:null;b:false;c:0;d:"";count:0}',
        ],
        'default-binding-default-once-expanded' => [
            ' $count:0; @function next(){$count:$count + 1 !global;@return $count;} @function read($first:next(),$second:$first + next()){@return $second;} .a{v:read();count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              count: 2;
            }
            RESULT,
        ],
        'default-binding-default-once-compressed' => [
            ' $count:0; @function next(){$count:$count + 1 !global;@return $count;} @function read($first:next(),$second:$first + next()){@return $second;} .a{v:read();count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:3;count:2}',
        ],
        'default-binding-mixin-default-once-expanded' => [
            ' $count:0; @function next(){$count:$count + 1 !global;@return $count;} @mixin emit($first:next(),$second:$first + next()){v:$second;} .a{@include emit;count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              count: 2;
            }
            RESULT,
        ],
        'default-binding-mixin-default-once-compressed' => [
            ' $count:0; @function next(){$count:$count + 1 !global;@return $count;} @mixin emit($first:next(),$second:$first + next()){v:$second;} .a{@include emit;count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:3;count:2}',
        ],
        'default-binding-rest-default-expanded' => [
            '@use "sass:meta"; @function read($first:1,$args...){@return ($first,meta.keywords($args));} .a{v:meta.inspect(read($extra:3));}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 1, (extra: 3);
            }
            RESULT,
        ],
        'default-binding-required-before-default-expanded' => [
            '@function fail(){@error "default ran";} @function read($first:fail(),$second){@return $first;} .a{v:read();}',
            [],
            Style::EXPANDED,
            MissingArgumentException::class,
            'Missing argument $second.',
        ],
        'default-binding-required-before-default-compressed' => [
            '@function fail(){@error "default ran";} @function read($first:fail(),$second){@return $first;} .a{v:read();}',
            [],
            Style::COMPRESSED,
            MissingArgumentException::class,
            'Missing argument $second.',
        ],
        'default-binding-unknown-before-default-expanded' => [
            '@function fail(){@error "default ran";} @function read($first:fail()){@return $first;} .a{v:read($extra:3);}',
            [],
            Style::EXPANDED,
            UnknownParameterException::class,
            'No parameter named $extra.',
        ],
        'default-binding-unknown-before-default-compressed' => [
            '@function fail(){@error "default ran";} @function read($first:fail()){@return $first;} .a{v:read($extra:3);}',
            [],
            Style::COMPRESSED,
            UnknownParameterException::class,
            'No parameter named $extra.',
        ],
    ]);
});
