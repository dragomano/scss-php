<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\ExtendOutsideStyleRuleException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Compiler', function () {
    it('bridges normalization errors in loaded Sass modules and recovers', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            'broken.sass' => ".bad\n  color: red)",
        ]));

        expect(fn() => $compiler->compileString('@use "broken";'))
            ->toThrow(function (CompilationSyntaxException $error) {
                expect($error->getMessage())->toBe("Unexpected ')' at line 2.")
                    ->and($error->sourceLine)->toBe(2)
                    ->and($error->sourceColumn)->toBe(1)
                    ->and($error->getPrevious())->toBeInstanceOf(SassSyntaxException::class);
            });

        expect($compiler->compileString(".ok\n  width: 2px", Syntax::SASS))->toEqualCss(
            ".ok {\n  width: 2px;\n}",
        );
    });

    it(
        'converts syntax errors in loaded modules and preserves their source positions',
        function () {
            $loader = new MemoryLoader([
                'broken.scss' => ".rule { color: red; }\n  @use \"sass:math\";",
            ]);

            $compiler = new Compiler(loader: $loader);

            expect(fn() => $compiler->compileString('@use "broken";'))
                ->toThrow(function (CompilationSyntaxException $exception) {
                    expect($exception->sourceLine)->toBe(2)
                        ->and($exception->sourceColumn)->toBe(3)
                        ->and($exception->getPrevious())->toBeInstanceOf(
                            DirectiveOrderException::class,
                        );
                });
        },
    );

    it('can compile SCSS after a syntax failure in plain CSS mode', function () {
        $compiler = new Compiler();

        expect(fn() => $compiler->compileString('.a {} @use "sass:math";', Syntax::CSS))
            ->toThrow(CompilationSyntaxException::class);

        expect($compiler->compileString('$color: red; .a { color: $color; }'))
            ->toEqualCss(".a {\n  color: red;\n}");
    });

    it('compiles basic color to hex in compressed style', function () {
        $compiler = new Compiler(options: new CompilerOptions(
            style: Style::COMPRESSED,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));
        $css      = $compiler->compileString('.test { color: rgb(255, 0, 0); }');

        expect($css)->toContain('#f00');
    });

    it('compiles basic color without hex conversion by default', function () {
        $compiler = new Compiler();
        $css      = $compiler->compileString('.test { color: rgb(255, 0, 0); }');

        expect($css)->toContain('rgb(255, 0, 0)');
    });

    it('throws for invalid indented sass before compilation', function () {
        $compiler = new Compiler();
        $source   = ".grid\n  color: rgb(255, 0, 0\n";

        expect(fn() => $compiler->compileString($source, Syntax::SASS))
            ->toThrow(
                CompilationSyntaxException::class,
                "Expected closing ')' for '(' opened at line 2.",
            );
    });

    it('compiles an empty bracketed list in indented sass', function () {
        expect((new Compiler())->compileString("a\n  b: []", Syntax::SASS))->toEqualCss(
            "a {\n  b: [];\n}",
        );
    });

    it('compiles a bracketed list after an opening line break in indented sass', function () {
        expect((new Compiler())->compileString("a\n  b: [\n    c]", Syntax::SASS))->toEqualCss(
            "a {\n  b: [c];\n}",
        );
    });

    it('compiles a bracketed list before a closing line break in indented sass', function () {
        expect((new Compiler())->compileString("a\n  b: [c\n    ]", Syntax::SASS))->toEqualCss(
            "a {\n  b: [c];\n}",
        );
    });

    it(
        'compiles a multiline bracketed list after an opening line break in indented sass',
        function () {
            expect(
                (new Compiler())->compileString("a\n  b: [\n    c d]", Syntax::SASS),
            )->toEqualCss(
                "a {\n  b: [c d];\n}",
            );
        },
    );

    it('compiles a multiline bracketed list between values in indented sass', function () {
        expect((new Compiler())->compileString("a\n  b: [c\n    d]", Syntax::SASS))->toEqualCss(
            "a {\n  b: [c d];\n}",
        );
    });

    it(
        'compiles a multiline bracketed list before a closing line break in indented sass',
        function () {
            expect(
                (new Compiler())->compileString("a\n  b: [c d\n    ]", Syntax::SASS),
            )->toEqualCss(
                "a {\n  b: [c d];\n}",
            );
        },
    );

    it(
        'throws for unexpected closing parentheses in indented sass before compilation',
        function () {
            $compiler = new Compiler();
            $source   = ".grid\n  color: red)\n";

            expect(fn() => $compiler->compileString($source, Syntax::SASS))
                ->toThrow(CompilationSyntaxException::class, "Unexpected ')' at line 2.");
        },
    );

    it('throws for unterminated strings in indented sass before compilation', function () {
        $compiler = new Compiler();
        $source   = ".grid\n  content: \"red\n";

        expect(fn() => $compiler->compileString($source, Syntax::SASS))
            ->toThrow(
                CompilationSyntaxException::class,
                'Unterminated string starting at line 2.',
            );
    });

    it(
        'auto-closes unterminated multiline comments in indented sass before compilation',
        function () {
            $compiler = new Compiler();
            $source   = ".grid\n  /* comment\n";

            expect(fn() => $compiler->compileString($source, Syntax::SASS))
                ->not->toThrow(CompilationSyntaxException::class);
        },
    );

    it(
        'throws for incomplete directive headers in indented sass before compilation',
        function () {
            $compiler = new Compiler();
            $source   = "@for\n\ntext\n  color: red\n";

            expect(fn() => $compiler->compileString($source, Syntax::SASS))
                ->toThrow(
                    CompilationSyntaxException::class,
                    "Incomplete directive header for '@for' at line 1.",
                );
        },
    );

    it('throws for directive header continuations separated by an empty line', function () {
        $compiler = new Compiler();
        $source   = "@for\n\n  \$i from 1 through 3\n    color: #000\n";

        expect(fn() => $compiler->compileString($source, Syntax::SASS))
            ->toThrow(
                CompilationSyntaxException::class,
                "Directive header continuation for '@for' cannot be separated by an empty line after line 1.",
            );
    });

    it('throws for root declarations emitted directly from @for in scss', function () {
        $compiler = new Compiler();
        $source   = <<<'SCSS'
        @for $i from 1 through 3 {
          color: red;
        }
        SCSS;

        expect(fn() => $compiler->compileString($source))
            ->toThrow(SassErrorException::class, '@error: Expected identifier.');
    });

    it('throws a domain exception for a root-level @extend in scss', function () {
        $compiler = new Compiler();

        expect(fn() => $compiler->compileString('@extend b;'))
            ->toThrow(
                ExtendOutsideStyleRuleException::class,
                '@extend may only be used within style rules.',
            );
    });

    it('throws a domain exception for a root-level @extend in indented sass', function () {
        $compiler = new Compiler();
        $source   = "@extend b\n  !optional\n";

        expect(fn() => $compiler->compileString($source, Syntax::SASS))
            ->toThrow(
                ExtendOutsideStyleRuleException::class,
                '@extend may only be used within style rules.',
            );
    });

    it('still compiles @extend nested inside a style rule', function () {
        $compiler = new Compiler();

        expect($compiler->compileString('.a { @extend .b; } .b { color: red; }'))
            ->toEqualCss(".b, .a {\n  color: red;\n}");
    });
});
