<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Style;

describe('Duplicate explicit keyword arguments', function () {
    it(
        'rejects syntax before evaluating arguments and preserves compiler reuse',
        function (string $source, Style $style) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            expect(fn() => $compiler->compileString($source))
                ->toThrow(function (CompilationSyntaxException $error) {
                    expect($error->getMessage())->toBe('Duplicate argument.')
                        ->and($error->getPrevious())->toBeInstanceOf(
                            SassSyntaxException::class,
                        );
                    /** @var SassSyntaxException $previous */
                    $previous = $error->getPrevious();
                    expect($error->sourceLine)->toBe($previous->sourceLine)
                        ->and($error->sourceColumn)->toBe($previous->sourceColumn);
                });

            $expected = /** @lang text */ <<<'CSS'
            .recovered {
              value: ok;
            }
            CSS;

            expect($compiler->compileString('.recovered { value: ok; }'))
                ->toEqualCss($style === Style::EXPANDED ? $expected : '.recovered{value:ok}');
        },
    )->with([
        'user function'         => [
            '@function f($a) { @return $a; } .audit { value: f($a: 1, $a: 2); }',
        ],
        'normalized identifier' => [
            '@function f($a_b) { @return $a_b; } .audit { value: f($a_b: 1, $a-b: 2); }',
        ],
        'builtin'               => [
            '@use "sass:math"; .audit { value: math.round($number: 1, $number: 2); }',
        ],
        'unknown function'      => ['.audit { value: unknown($a: 1, $a: 2); }'],
        'var'                   => ['.audit { value: var($a: 1, $a: 2); }'],
        'dynamic function'      => [
            '$name: unknown; .audit { value: #{$name}($a: 1, $a: 2); }',
        ],
        'mixin'                 => [
            '@mixin m($a) { value: $a; } .audit { @include m($a: 1, $a: 2); }',
        ],
        'content'               => [
            '@mixin m { @content($a: 1, $a: 2); } .audit { @include m using($a) { value: $a; } }',
        ],
        'saved function'        => [
            '@use "sass:meta"; @function f($a) { @return $a; } .audit { value: meta.call(meta.get-function("f"), $a: 1, $a: 2); }',
        ],
        'saved mixin'           => [
            '@use "sass:meta"; @mixin m($a) { value: $a; } .audit { @include meta.apply(meta.get-mixin("m"), $a: 1, $a: 2); }',
        ],
        'unexecuted body'       => [
            '@function unused() { @return unknown($a: 1, $a: 2); } .audit { value: ok; }',
        ],
        'unexecuted branch'     => ['@if false { .audit { value: unknown($a: 1, $a: 2); } }'],
        'nested call'           => [
            '@function f($a) { @return $a; } .audit { value: f($a: f($a: 1), $a: 2); }',
        ],
        'spread between names'  => [
            '@function f($a) { @return $a; } .audit { value: f($a: 1, ()..., $a: 2); }',
        ],
        'unevaluated values'    => [
            '@function fail() { @error "value evaluated"; } .audit { value: unknown($a: fail(), $a: fail()); }',
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);

    it(
        'preserves valid independent calls, case-sensitive names and map overrides',
        function (Style $style) {
            $source = <<<'SCSS'
            @function f($a) { @return $a; }
            @mixin m($a, $A) { sum: $a + $A; }
            .audit {
              nested: f($a: f($a: 1));
              sibling: f($a: 2);
              override: f($a: 1, ("a": 3)...);
              @include m($a: 1, $A: 2);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .audit {
              nested: 1;
              sibling: 2;
              override: 3;
              sum: 3;
            }
            CSS;

            expect((new Compiler(new CompilerOptions(style: $style)))->compileString($source))
                ->toEqualCss(
                    $style === Style::EXPANDED ? $expected : '.audit{nested:1;sibling:2;override:3;sum:3}',
                );
        },
    )->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
