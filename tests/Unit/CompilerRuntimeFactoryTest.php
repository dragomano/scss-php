<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\CompilerRuntimeFactory;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassNumber;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Tests\Support\MemoryLoader;

describe('CompilerRuntimeFactory', function () {
    it(
        'returns a ready graph for recursive functions and nested Sass and CSS modules',
        function () {
            $runtime = CompilerRuntimeFactory::create(
                new CompilerContext(),
                new CompilerOptions(),
                new MemoryLoader([
                    '/_inner.scss' => '.inner { width: calc(2px + 3px); }',
                    '/_outer.scss' => '@use "inner"; @function twice($value) { @return $value * 2; } .outer { width: twice(3px); }',
                    '/_plain.css' => '.plain { width: var(--width); }',
                ]),
                new Parser(),
                new NullLogger(),
            );

            $source = '@use "outer"; @use "plain"; $base: 2px; @function total($n) { @if $n == 0 { @return 0px; } @return $base + total($n - 1); } .result { width: total(3); }';

            $parsed = $runtime->frontend()->parse($source);

            $expected = /** @lang text */ <<<'CSS'
            .inner {
              width: 5px;
            }

            .outer {
              width: 6px;
            }

            .plain {
              width: var(--width);
            }
            .result {
              width: 6px;
            }
            CSS;

            expect(
                $runtime->dispatcher()->compile($parsed->ast, new Environment()),
            )->toEqualCss(
                $expected,
            );
        },
    );

    it('keeps separately assembled graphs bound to their own active contexts', function () {
        $firstContext  = new CompilerContext();
        $secondContext = new CompilerContext();
        $options       = new CompilerOptions(verboseLogging: true);

        $loader = new MemoryLoader([
            '/_theme.scss' => '$size: 1px !default; .theme { width: $size; }',
        ]);

        $parser = new Parser();
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $files = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->files[] = $context['sourceFile'];
            }
        };

        $first  = CompilerRuntimeFactory::create(
            $firstContext,
            $options,
            $loader,
            $parser,
            $logger,
        );
        $second = CompilerRuntimeFactory::create(
            $secondContext,
            $options,
            $loader,
            $parser,
            $logger,
        );

        $firstContext->enterCompilation('first.scss');
        $secondContext->enterCompilation('second.scss');

        $firstEnvironment  = new Environment();
        $secondEnvironment = new Environment();

        $firstAst  = $first->frontend()->parse(
            '@use "sass:math" as calc; @use "theme" with ($size: 3px); @debug "first";',
        )->ast;
        $secondAst = $second->frontend()->parse(
            '@use "sass:list" as calc; @use "theme" with ($size: 5px); @debug "second";',
        )->ast;

        expect($first->dispatcher()->compile($firstAst, $firstEnvironment))->toEqualCss(
            ".theme {\n  width: 3px;\n}",
        )
            ->and($second->dispatcher()->compile($secondAst, $secondEnvironment))->toEqualCss(
                ".theme {\n  width: 5px;\n}",
            )
            ->and($logger->files)->toBe(['first.scss', 'second.scss']);

        $firstValue  = $first->evaluation()->evaluate(
            $first->frontend()->parseInlineExpression('calc.div(12px, 3)'),
            $firstEnvironment,
        );
        $secondValue = $second->evaluation()->evaluate(
            $second->frontend()->parseInlineExpression('calc.length(1 2)'),
            $secondEnvironment,
        );

        expect($firstValue)->toBeInstanceOf(SassNumber::class)
            ->and($secondValue)->toBeInstanceOf(SassNumber::class);

        /** @var SassNumber $firstValue */
        /** @var SassNumber $secondValue */
        expect($firstValue->value)->toBe(4.0)
            ->and($firstValue->unit)->toBe('px')
            ->and($secondValue->value)->toBe(2)
            ->and($firstContext->callableDepth()->depth())->toBe(0)
            ->and($secondContext->callableDepth()->depth())->toBe(0);
    });
});
