<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Style;
use Bugo\SCSS\StylesheetParserInterface;

describe('Content AST execution', function () {
    it(
        'executes repeated content calls without returning to the expression parser',
        function () {
            $parser = new class implements
                StylesheetParserInterface,
                ExpressionParserInterface {
                public int $stylesheets = 0;

                public function parse(
                    string $source,
                    ParseOptions $options = new ParseOptions(),
                ): ParsedStylesheet {
                    $this->stylesheets++;

                    return (new Parser())->parse($source, $options);
                }

                public function parseInlineExpression(
                    string $expr,
                    ParseOptions $options = new ParseOptions(),
                ): AstNode {
                    throw new LogicException('Content arguments were parsed during execution.');
                }
            };

            $compiler = new Compiler(parser: $parser);

            $source = <<<'SCSS'
            @mixin m { @for $i from 1 through 3 { @content($i); } }
            .audit { @include m using($value) { value: $value; } }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .audit {
              value: 1;
              value: 2;
              value: 3;
            }
            CSS;

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected)
                ->and($parser->stylesheets)->toBe(2);
        },
    );

    it(
        'rejects duplicates before missing or empty content can suppress syntax checks',
        function (string $source, Style $style) {
            $compiler = new Compiler(new CompilerOptions(
                style: $style,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect(fn() => $compiler->compileString($source))->toThrow(
                function (CompilationSyntaxException $error) {
                    expect($error->getMessage())->toBe('Duplicate argument.')
                        ->and($error->getPrevious())->toBeInstanceOf(
                            SassSyntaxException::class,
                        );
                },
            );
            expect($compiler->compileString('.recovered { value: ok; }'))->toContain('ok');
        },
    )->with([
        'unused mixin' => ['@mixin unused { @content($a: 1, $a: 2); }'],
        'unexecuted branch' => [
            '@mixin m { @if false { @content($a: 1, $a: 2); } } .audit { @include m; }',
        ],
        'missing block' => ['@mixin m { @content($a: 1, $a: 2); } .audit { @include m; }'],
        'empty block' => ['@mixin m { @content($a: 1, $a: 2); } .audit { @include m {} }'],
    ])->with([
        'expanded' => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);

    it('preserves argument evaluation, captured scopes and valid spread calls', function (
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
        'content-positional' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x) { @content($x + 1); } .audit { @include m(2) using($value) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($value:3); } .audit { @include m using($value) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-normalized' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($some_name:3); } .audit { @include m using($some-name) { value:$some-name; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-list-spread' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content((1,2)...); } .audit { @include m using($x,$y) { value:$x + $y; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-map-spread' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(("value":3)...); } .audit { @include m using($value) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-arglist-forward' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @content($args...); } .audit { @include m($value:3) using($value) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-repeat-execution' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @for $i from 1 through 3 { @content($i); } } .audit { @include m using($value) { value-#{$value}:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value-1: 1;
              value-2: 2;
              value-3: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value-1:1;value-2:2;value-3:3}
            CSS,
        ],
        'content-closure' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { $x:3; @content($x); } $x:9; .audit { @include m using($value) { value:$value + $x; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 12;
            }
            CSS,
            <<<'CSS'
            .audit{value:12}
            CSS,
        ],
        'content-no-passed-block' => [
            <<<'SCSS'
            @use "sass:meta"; @function fail() { @error "evaluated"; } @mixin m { @content(fail()); } .audit { @include m; value:ok; }
            SCSS,
            <<<'CSS'
            .audit {
              value: ok;
            }
            CSS,
            <<<'CSS'
            .audit{value:ok}
            CSS,
        ],
        'content-unused-expression' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin unused { @content(unknown($x)); } .audit { value:ok; }
            SCSS,
            <<<'CSS'
            .audit {
              value: ok;
            }
            CSS,
            <<<'CSS'
            .audit{value:ok}
            CSS,
        ],
        'content-query' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @if false { @content(unknown($x)); } } .audit { value:meta.accepts-content(meta.get-mixin("m")); }
            SCSS,
            <<<'CSS'
            .audit {
              value: true;
            }
            CSS,
            <<<'CSS'
            .audit{value:true}
            CSS,
        ],
        'content-literal-slash' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(10px/2); } .audit { @include m using($value) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 5px;
            }
            CSS,
            <<<'CSS'
            .audit{value:5px}
            CSS,
        ],
        'content-strings' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content("a,b",(a:(b:2))); } .audit { @include m using($x,$y) { first:$x; second:meta.inspect($y); } }
            SCSS,
            <<<'CSS'
            .audit {
              first: "a,b";
              second: (a: (b: 2));
            }
            CSS,
            <<<'CSS'
            .audit{first:"a,b";second:(a:(b:2))}
            CSS,
        ],
        'content-default' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(); } .audit { @include m using($value:3) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
        'content-no-parentheses' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } .audit { @include m { value:ok; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: ok;
            }
            CSS,
            <<<'CSS'
            .audit{value:ok}
            CSS,
        ],
        'content-no-semicolon' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(3) } .audit { @include m using($value) { value:$value; } }
            SCSS,
            <<<'CSS'
            .audit {
              value: 3;
            }
            CSS,
            <<<'CSS'
            .audit{value:3}
            CSS,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);

    it(
        'evaluates arguments for an explicitly supplied empty content body',
        function (Style $style) {
            $compiler = new Compiler(new CompilerOptions(
                style: $style,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
            ));

            expect(
                fn() => $compiler->compileString(
                    '@function fail() { @error "evaluated"; } @mixin m { @content(fail()); } .audit { @include m {} value:ok; }',
                ),
            )
                ->toThrow(SassErrorException::class, '@error: evaluated');
        },
    )->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
