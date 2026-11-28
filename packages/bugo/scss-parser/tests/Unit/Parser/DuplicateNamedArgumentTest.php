<?php

declare(strict_types=1);

use Bugo\SCSS\Lexer\Token;
use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\ParseOptions;

describe('Duplicate named argument syntax', function () {
    it(
        'reports the repeated dollar token before execution',
        function (string $call, string $name, bool $trackLocations) {
            $source    = str_replace(
                'CALL',
                str_replace(
                    'NAME',
                    $name,
                    $call,
                ),
                ".audit {\n  value: CALL;\n}",
            );
            $duplicate = strrpos($source, '$' . $name);

            expect($duplicate)->not->toBeFalse();
            /** @var int $duplicate */
            $lineStart = strrpos(substr($source, 0, $duplicate), "\n");
            $options   = new ParseOptions(trackSourceLocations: $trackLocations);
            $tokens    = array_values(array_filter(
                (new Tokenizer())->tokenize($source, $options),
                fn(Token $token): bool => $token->start === $duplicate,
            ));

            expect(fn() => (new Parser())->parse($source, $options))
                ->toThrow(function (SassSyntaxException $error) use (
                    $source,
                    $duplicate,
                    $lineStart,
                    $trackLocations,
                    $tokens
                ) {
                    expect($error->getMessage())->toBe('Duplicate argument.')
                        ->and($error->sourceLine)->toBe($tokens[0]->line)
                        ->and($error->sourceColumn)->toBe($tokens[0]->column)
                        ->and($error->getPrevious())->toBeNull();

                    if ($trackLocations) {
                        expect($error->sourceLine)->toBe(
                            substr_count(substr($source, 0, $duplicate), "\n") + 1,
                        )
                            ->and($error->sourceColumn)->toBe(
                                $duplicate - ($lineStart === false ? -1 : $lineStart),
                            );
                    }
                });
        },
    )->with([
        'ordinary' => ['f($NAME: 1, $NAME: 2)'],
        'var'      => ['var($NAME: 1, $NAME: 2)'],
        'dynamic'  => ['#{"f"}($NAME: 1, $NAME: 2)'],
        'include'  => ['1; @include m($NAME: 1, $NAME: 2)'],
        'content'  => ['1; @content($NAME: 1, $NAME: 2)'],
    ])->with([
        'ascii'      => 'argument',
        'underscore' => 'some_name',
        'unicode'    => 'аргумент',
    ])->with([
        'tracked'   => true,
        'untracked' => false,
    ]);

    it(
        'treats underscores and hyphens as the same explicit identifier',
        function (string $source) {
            expect(fn() => (new Parser())->parse($source))->toThrow(
                SassSyntaxException::class,
                'Duplicate argument.',
            );
        },
    )->with([
        'ordinary' => ['.audit { value: f($some_name: 1, $some-name: 2); }'],
        'var'      => ['.audit { value: var($some-name: 1, $some_name: 2); }'],
        'include'  => ['@include m($some_name: 1, $some-name: 2);'],
        'content'  => ['@content($some-name: 1, $some_name: 2);'],
    ]);

    it('keeps names local to each call and preserves the raw AST', function () {
        $parser = new Parser();
        $node   = $parser->parseInlineExpression(
            'f($some_name: f($some_name: 1), $A: 2, $a: 3)',
        );

        expect($node)->toBeInstanceOf(FunctionNode::class);
        /** @var FunctionNode $node */
        $argument = $node->arguments[0];
        expect($argument)->toBeInstanceOf(NamedArgumentNode::class);
        /** @var NamedArgumentNode $argument */
        expect($argument->name)->toBe('some-name')
            ->and($argument->value)->toBeInstanceOf(FunctionNode::class)
            ->and($parser->parseInlineExpression('f($some_name: 4)'))->toBeInstanceOf(
                FunctionNode::class,
            );

        expect(fn() => $parser->parseInlineExpression('f($a: 1, $a: 2)'))->toThrow(
            SassSyntaxException::class,
        );
        expect($parser->parseInlineExpression('f($a: 3)'))->toBeInstanceOf(FunctionNode::class);
    });

    it('keeps a named argument before the closing comma of a call', function (string $name) {
        $node = (new Parser())->parseInlineExpression($name . '($some_name: 1,)');

        expect($node)->toBeInstanceOf(FunctionNode::class);
        /** @var FunctionNode $node */
        expect($node->arguments)->toHaveCount(1);

        $argument = $node->arguments[0];
        expect($argument)->toBeInstanceOf(NamedArgumentNode::class);
        /** @var NamedArgumentNode $argument */
        expect($argument->name)->toBe('some-name')
            ->and($argument->value)->toEqual(new NumberNode(1));
    })->with(['f', 'var']);

    it('does not infer duplicates from a spread expression', function () {
        $parser = new Parser();

        expect($parser->parseInlineExpression('f($a: 1, ("a": 2)...)'))->toBeInstanceOf(
            FunctionNode::class,
        )
            ->and($parser->parseInlineExpression('f(("a": 1)..., $a: 2)'))->toBeInstanceOf(
                FunctionNode::class,
            )
            ->and($parser->parseInlineExpression('f(("a_b": 1, "a-b": 2)...)'))->toBeInstanceOf(
                FunctionNode::class,
            );
    });
});
