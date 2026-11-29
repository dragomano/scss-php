<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\ComparisonListEvaluatorInterface;
use Bugo\SCSS\Services\ConditionalEvaluator;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Services\StringConcatenationEvaluator;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;
use Tests\Support\RuntimeFactory;

describe('ConditionalEvaluator', function () {
    // Keep commas in the callback body out of the ECS argument count.
    beforeEach((function () {
        $runtime = RuntimeFactory::createRuntime();

        $this->env = new Environment();

        $this->formattedValues   = [];
        $this->evaluatedValues   = [];
        $this->evaluationCalls   = [];

        $valueFactory = new ValueFactory();
        $serializer = new ValueSerializer();
        $output = mock(ValueSerializerInterface::class);
        $output->shouldReceive('serialize')->andReturnUsing(
            fn(SassValue $value, Style $style = Style::EXPANDED): string
                => $this->formattedValues[spl_object_id($value)] ?? $serializer->serialize(
                    $value,
                    $style,
                ),
        );

        $values = mock(ValueEvaluatorInterface::class);
        $values->shouldReceive('evaluate')->andReturnUsing(
            function (AstNode $node, Environment $env) use ($valueFactory): SassValue {
                $this->evaluationCalls[] = $node;

                return $this->evaluatedValues[spl_object_id($node)]
                    ?? $valueFactory->fromAst($node);
            },
        );
        $comparison = mock(ComparisonListEvaluatorInterface::class);
        $comparison->shouldReceive('evaluate')->andReturnNull();

        $format = null;
        $format = function (AstNode $node, Environment $env) use (&$format): string {
            $id = spl_object_id($node);

            if (isset($this->formattedValues[$id])) {
                return $this->formattedValues[$id];
            }

            return match (true) {
                $node instanceof StringNode,
                $node instanceof NumberNode,
                $node instanceof BooleanNode  => (string) $node,
                $node instanceof NullNode   => 'null',
                $node instanceof FunctionNode => $node->name . '(' . implode(', ', array_map(
                    fn(AstNode $argument): string => $format($argument, $env),
                    $node->arguments,
                )) . ')',
                $node instanceof ListNode => implode(
                    $node->separator === 'comma' ? ', ' : ' ',
                    array_map(
                        fn(AstNode $item): string => $format($item, $env),
                        $node->items,
                    ),
                ),
                default => 'node',
            };
        };

        $formatter = new class ($format) implements AstValueFormatterInterface {
            public function __construct(private readonly Closure $format) {}

            public function format(AstNode $node, Environment $env): string
            {
                return ($this->format)($node, $env);
            }
        };

        $this->evaluator = new ConditionalEvaluator(
            $runtime->condition(),
            new ValueComparator(),
            $runtime->text(),
            RuntimeFactory::createInterpolation($runtime),
            new SlashDivisionEvaluator($values),
            $formatter,
            $comparison,
            $output,
            new StringConcatenationEvaluator($output),
        );
    }));

    it('leaves non-logical lists for their own evaluation workflow', function (ListNode $list) {
        expect($this->evaluator->evaluateLogicalList($list, $this->env))->toBeNull()
            ->and($this->evaluationCalls)->toBe([]);
    })->with([
        'empty'           => [new ListNode()],
        'comma'           => [
            new ListNode([
                new BooleanNode(false),
                new StringNode('and'),
                new FunctionNode('skipped'),
            ], 'comma'),
        ],
        'quoted operator' => [
            new ListNode([
                new StringNode('left'),
                new StringNode('or', true),
                new StringNode('right'),
            ]),
        ],
        'comparison'      => [
            new ListNode([new NumberNode(1), new StringNode('<'), new NumberNode(2)]),
        ],
        'plain function'  => [new ListNode([new FunctionNode('foo'), new StringNode('bar')])],
    ]);

    it(
        'returns the evaluated left operand without visiting the skipped right operand',
        function (SassValue $value, string $operator) {
            $left  = new FunctionNode('left');
            $right = new FunctionNode('skipped');

            $this->evaluatedValues[spl_object_id($left)] = $value;

            $result = $this->evaluator->evaluateLogicalList(new ListNode([
                $left,
                new StringNode($operator),
                $right,
            ]), $this->env);

            expect($result)->toBe($value)
                ->and($this->evaluationCalls)->toBe([$left]);
        },
    )->with([
        'false and'      => [fn() => SassBoolean::fromBool(false), 'and'],
        'null and'       => [fn() => SassNull::instance(), 'and'],
        'true or'        => [fn() => SassBoolean::fromBool(true), 'or'],
        'zero or'        => [fn() => new SassNumber(0), 'or'],
        'empty text or'  => [fn() => new SassString('', true), 'or'],
        'empty list or'  => [fn() => new SassList(), 'or'],
        'calculation or' => [fn() => new SassCssFunction('calc', [new SassNumber(0)]), 'or'],
    ]);

    it(
        'visits the selected right operand once and keeps its identity',
        function (SassValue $value, string $operator) {
            $left     = new FunctionNode('left');
            $right    = new FunctionNode('right');
            $selected = new SassList(
                [
                    SassNull::instance(),
                    SassBoolean::fromBool(false),
                ],
                'comma',
                true,
            );

            $this->evaluatedValues[spl_object_id($left)]  = $value;
            $this->evaluatedValues[spl_object_id($right)] = $selected;

            $result = $this->evaluator->evaluateLogicalList(new ListNode([
                $left,
                new StringNode($operator),
                $right,
            ]), $this->env);

            expect($result)->toBe($selected)
                ->and($this->evaluationCalls)->toBe([$left, $right]);
        },
    )->with([
        'false or' => [fn() => SassBoolean::fromBool(false), 'or'],
        'null or'  => [fn() => SassNull::instance(), 'or'],
        'true and' => [fn() => SassBoolean::fromBool(true), 'and'],
        'zero and' => [fn() => new SassNumber(0), 'and'],
    ]);

    it('evaluates special url() arguments using formatted concatenated values', function () {
        $quotedArgument = new SassNumber(1);
        $plainArgument  = new SassNumber(2);

        $this->formattedValues[spl_object_id($quotedArgument)] = '"foo" + "bar"';
        $this->formattedValues[spl_object_id($plainArgument)]  = 'foo + bar';

        $quotedResult = $this->evaluator->evaluateSpecialUrlFunction(
            'url',
            [$quotedArgument],
            $this->env,
        );
        $plainResult  = $this->evaluator->evaluateSpecialUrlFunction(
            'url',
            [$plainArgument],
            $this->env,
        );

        expect($quotedResult)->toBeInstanceOf(SassCssFunction::class)
            ->and($quotedResult->arguments[0])->toBeInstanceOf(SassString::class)
            ->and($quotedResult->arguments[0]->value)->toBe('foobar')
            ->and($quotedResult->arguments[0]->quoted)->toBeTrue()
            ->and($plainResult)->toBeInstanceOf(SassCssFunction::class)
            ->and($plainResult->arguments[0])->toBeInstanceOf(SassString::class)
            ->and($plainResult->arguments[0]->value)->toBe('foobar')
            ->and($plainResult->arguments[0]->quoted)->toBeFalse();
    });

    it('detects inline if list conditions when a space list is evaluated', function () {
        $condition = new StringNode('condition');

        $this->evaluatedValues[spl_object_id($condition)] = new SassList([
            SassBoolean::fromBool(false),
            new SassString('or'),
            SassBoolean::fromBool(true),
        ], 'space');

        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                $condition,
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('yes');
    });

    it('expands spread arguments when decoding legacy if() clauses', function () {
        $spreadValue = new ListNode([new NumberNode(5)], 'space');

        $singleSpread = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new BooleanNode(true),
                new SpreadArgumentNode($spreadValue),
            ],
            $this->env,
        );

        $nullSpread = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new BooleanNode(true),
                new NumberNode(7),
                new SpreadArgumentNode(new NullNode()),
            ],
            $this->env,
        );

        expect($singleSpread)->toBeInstanceOf(SassNumber::class)
            ->and($singleSpread->value)->toBe(5)
            ->and($nullSpread)->toBeInstanceOf(SassNumber::class)
            ->and($nullSpread->value)->toBe(7);
    });

    it('returns css expressions for unquoted inline if strings and functions', function () {
        $plainCondition    = new StringNode('condition');
        $booleanCondition  = new StringNode('boolean-condition');
        $functionCondition = new StringNode('function-condition');
        $formattedFunction = new SassCssFunction('calc', [new SassString('1px')]);

        $this->evaluatedValues[spl_object_id($plainCondition)]    = new SassString(
            'screen and (color)',
        );
        $this->evaluatedValues[spl_object_id($booleanCondition)]  = new SassString('1 >= 0');
        $this->evaluatedValues[spl_object_id($functionCondition)] = $formattedFunction;

        $plainResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                $plainCondition,
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        $booleanResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                $booleanCondition,
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        $functionResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                $functionCondition,
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        expect($plainResult)->toBeInstanceOf(SassString::class)
            ->and($plainResult->value)->toBe('if(screen and (color): yes; else: no)')
            ->and($booleanResult)->toBeInstanceOf(SassString::class)
            ->and($booleanResult->value)->toBe('yes')
            ->and($functionResult)->toBeInstanceOf(SassString::class)
            ->and($functionResult->value)->toBe('if(calc(1px): yes; else: no)');
    });

    it(
        'uses Sass truthiness in legacy if conditions',
        function (AstNode $condition, string $expected) {
            $result = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [
                    $condition,
                    new StringNode('yes'),
                    new StringNode('no'),
                ],
                $this->env,
                allowCssConditions: false,
            );

            expect($result)->toEqual(new SassString($expected));
        },
    )->with([
        'unquoted string' => [new StringNode('screen'), 'yes'],
        'CSS function' => [new FunctionNode('unknown-css'), 'yes'],
        'and' => [
            new ListNode([
                new StringNode('screen'),
                new StringNode('and'),
                new BooleanNode(false),
            ]),
            'no',
        ],
        'or' => [
            new ListNode([
                new StringNode('screen'),
                new StringNode('or'),
                new BooleanNode(false),
            ]),
            'yes',
        ],
        'not' => [new ListNode([new StringNode('not'), new StringNode('screen')]), 'no'],
        'space list' => [
            new ListNode([new StringNode('screen'), new StringNode('primary')]),
            'yes',
        ],
        'false' => [new BooleanNode(false), 'no'],
    ]);

    it('falls back to truthiness for non-string inline if conditions', function () {
        $condition = new StringNode('condition');

        $this->evaluatedValues[spl_object_id($condition)] = new SassNumber(1);

        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                $condition,
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('yes');
    });

    it('returns null for empty arguments', function () {
        expect($this->evaluator->evaluateInlineIfFunction('if', [], $this->env))->toBeNull();
    });

    it('recognizes likely sass boolean condition strings', function () {
        $this->env->getCurrentScope()->setVariableLocal('flag', SassBoolean::fromBool(false));

        $empty = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new StringNode(''), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $variable = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new StringNode('$flag'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $negated = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new StringNode('not $flag'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $comparison = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new StringNode('1 >= 0'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $css = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new StringNode('screen'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        expect($empty)->toBeInstanceOf(SassString::class)
            ->and($empty->value)->toBe('if(: yes; else: no)')
            ->and($variable)->toBeInstanceOf(SassString::class)
            ->and($variable->value)->toBe('no')
            ->and($negated)->toBeInstanceOf(SassString::class)
            ->and($negated->value)->toBe('yes')
            ->and($comparison)->toBeInstanceOf(SassString::class)
            ->and($comparison->value)->toBe('yes')
            ->and($css)->toBeInstanceOf(SassString::class)
            ->and($css->value)->toBe('if(screen: yes; else: no)');
    });

    it(
        'collapses url string concatenation with quotes escapes and empty segments',
        function () {
            $concatArg         = new SassNumber(10);
            $escapedQuoteArg   = new SassNumber(11);
            $escapedSlashArg   = new SassNumber(12);
            $plainFormattedArg = new SassNumber(13);
            $emptyCombinedArg  = new SassNumber(14);

            $this->formattedValues[spl_object_id($concatArg)]         = '"foo" + "bar"';
            $this->formattedValues[spl_object_id($escapedQuoteArg)]   = '"a\\"b" + "c"';
            $this->formattedValues[spl_object_id($escapedSlashArg)]   = '"a\\\\b" + "c"';
            $this->formattedValues[spl_object_id($plainFormattedArg)] = ' plain-value ';
            $this->formattedValues[spl_object_id($emptyCombinedArg)]  = ' + ';

            $concat         = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [$concatArg],
                $this->env,
            );
            $escapedQuote   = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [$escapedQuoteArg],
                $this->env,
            );
            $escapedSlash   = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [$escapedSlashArg],
                $this->env,
            );
            $plainFormatted = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [$plainFormattedArg],
                $this->env,
            );
            $emptyCombined  = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [$emptyCombinedArg],
                $this->env,
            );
            $plain          = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [new SassString(' plain-value ')],
                $this->env,
            );
            $onlyOperator   = $this->evaluator->evaluateSpecialUrlFunction(
                'url',
                [new SassString(' + ')],
                $this->env,
            );

            expect($concat)->toBeInstanceOf(SassCssFunction::class)
                ->and($concat->arguments[0])->toBeInstanceOf(SassString::class)
                ->and($concat->arguments[0]->value)->toBe('foobar')
                ->and($concat->arguments[0]->quoted)->toBeTrue()
                ->and($escapedQuote->arguments[0]->value)->toBe('a\\"bc')
                ->and($escapedQuote->arguments[0]->quoted)->toBeTrue()
                ->and($escapedSlash->arguments[0]->value)->toBe('a\\\\bc')
                ->and($escapedSlash->arguments[0]->quoted)->toBeTrue()
                ->and($plainFormatted->arguments[0]->value)->toBe('plain-value')
                ->and($plainFormatted->arguments[0]->quoted)->toBeFalse()
                ->and($emptyCombined->arguments[0]->value)->toBe('+')
                ->and($emptyCombined->arguments[0]->quoted)->toBeFalse()
                ->and($plain->arguments[0]->value)->toBe(' plain-value ')
                ->and($plain->arguments[0]->quoted)->toBeFalse()
                ->and($onlyOperator->arguments[0]->value)->toBe(' + ')
                ->and($onlyOperator->arguments[0]->quoted)->toBeFalse();
        },
    );

    it('combines inline if list conditions for or and and css expressions', function () {
        $orResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new StringNode('screen'),
                new StringNode('or'),
                new StringNode('print'),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $andResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new StringNode('screen'),
                new StringNode('and'),
                new StringNode('print'),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        expect($orResult)->toBeInstanceOf(SassString::class)
            ->and($orResult->value)->toBe('if(screen or print: yes; else: no)')
            ->and($andResult)->toBeInstanceOf(SassString::class)
            ->and($andResult->value)->toBe('if(screen and print: yes; else: no)');
    });

    it(
        'collapses inline if logical lists to boolean results when css parts are absent',
        function () {
            $orResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new BooleanNode(false),
                    new StringNode('or'),
                    new BooleanNode(false),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            $andFalseResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new BooleanNode(true),
                    new StringNode('and'),
                    new BooleanNode(false),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            $andTrueResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new BooleanNode(true),
                    new StringNode('and'),
                    new BooleanNode(true),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            expect($orResult)->toBeInstanceOf(SassString::class)
                ->and($orResult->value)->toBe('no')
                ->and($andFalseResult->value)->toBe('no')
                ->and($andTrueResult->value)->toBe('yes');
        },
    );

    it(
        'handles not inline if list conditions for empty boolean and css expressions',
        function () {
            $emptyResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new StringNode('not'),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            $boolResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new StringNode('not'),
                    new BooleanNode(true),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            $cssResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new StringNode('not'),
                    new StringNode('screen and print'),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            $recursiveResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new StringNode('not'),
                    new BooleanNode(false),
                    new StringNode('or'),
                    new BooleanNode(false),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            $multiItemResult = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [new ListNode([
                    new StringNode('not'),
                    new StringNode('screen'),
                    new StringNode('print'),
                ], 'space'), new StringNode('yes'), new StringNode('no')],
                $this->env,
            );

            expect($emptyResult)->toBeInstanceOf(SassString::class)
                ->and($emptyResult->value)->toBe('no')
                ->and($boolResult->value)->toBe('no')
                ->and($cssResult->value)->toBe('if(not (screen and print): yes; else: no)')
                ->and($recursiveResult->value)->toBe('yes')
                ->and($multiItemResult->value)->toBe('if(not screen print: yes; else: no)');
        },
    );

    it('evaluates inline if list comparisons and fallbacks', function () {
        $comparisonResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new NumberNode(2),
                new StringNode('>'),
                new NumberNode(1),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $singleResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new BooleanNode(true),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        $fallbackResult = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new StringNode('screen'),
                new StringNode('print'),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        expect($comparisonResult)->toBeInstanceOf(SassString::class)
            ->and($comparisonResult->value)->toBe('yes')
            ->and($singleResult->value)->toBe('yes')
            ->and($fallbackResult->value)->toBe('if(screen print: yes; else: no)');
    });

    it('evaluates inline if list comparisons only for supported operators', function () {
        $single = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new ListNode([new NumberNode(1)], 'space'),
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        $unsupported = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new ListNode([
                    new NumberNode(1),
                    new StringNode('~='),
                    new NumberNode(1),
                ], 'space'),
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        $supported = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new ListNode([
                    new NumberNode(2),
                    new StringNode('>='),
                    new NumberNode(1),
                ], 'space'),
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        expect($single)->toBeInstanceOf(SassString::class)
            ->and($single->value)->toBe('yes')
            ->and($unsupported->value)->toBe('if(1 ~= 1: yes; else: no)')
            ->and($supported->value)->toBe('yes');
    });

    it(
        'evaluates plain space-separated operands through the regular value workflow',
        function () {
            $orResult = $this->evaluator->evaluateLogicalList(new ListNode([
                new StringNode('alpha'),
                new StringNode('beta'),
                new StringNode('or'),
                new BooleanNode(true),
            ], 'space'), $this->env);

            $andResult = $this->evaluator->evaluateLogicalList(new ListNode([
                new BooleanNode(true),
                new StringNode('and'),
                new StringNode('alpha'),
                new StringNode('beta'),
            ], 'space'), $this->env);

            expect($orResult)->toEqual(
                new SassList([new SassString('alpha'), new SassString('beta')]),
            )
                ->and($andResult)->toEqual($orResult);
        },
    );

    it('handles a lone not marker and preserves surrounding list items', function () {
        $emptyResult = $this->evaluator->evaluateLogicalList(new ListNode([
            new StringNode('not'),
        ], 'space'), $this->env);

        $nullResult = $this->evaluator->evaluateLogicalList(new ListNode([
            new StringNode('not'),
            new StringNode('alpha'),
            new StringNode('beta'),
        ], 'space'), $this->env);

        expect($emptyResult)->toBeInstanceOf(SassBoolean::class)
            ->and($emptyResult->value)->toBeFalse()
            ->and($nullResult)->toEqual(
                new SassList([SassBoolean::fromBool(false), new SassString('beta')]),
            );
    });

    it(
        'negates literal false and null before preserving subsequent operands',
        function (AstNode $operand) {
            $items = [new StringNode('not'), $operand, new StringNode('tail')];

            expect($this->evaluator->evaluateLogicalList(new ListNode($items), $this->env))
                ->toEqual(new SassList([SassBoolean::fromBool(true), new SassString('tail')]))
                ->and($this->evaluationCalls)->not->toContain($operand);
        },
    )->with([new BooleanNode(false), new NullNode()]);

    it(
        'leaves unsupported operator positions unresolved without repeating their evaluation',
        function () {
            $operand = [new StringNode('alpha'), new StringNode('not'), new StringNode('beta')];

            $orResult = $this->evaluator->evaluateLogicalList(new ListNode([
                new BooleanNode(false), new StringNode('or'), ...$operand,
            ]), $this->env);

            $andResult = $this->evaluator->evaluateLogicalList(new ListNode([
                new BooleanNode(true), new StringNode('and'), ...$operand,
            ]), $this->env);

            expect($orResult)->toBeNull()
                ->and($andResult)->toBeNull()
                ->and($this->evaluationCalls)->toHaveCount(2);
        },
    );

    it('expands named arguments inside spread lists', function () {
        $syntax = new ListNode([new NamedArgumentNode('if-true', new NumberNode(5))], 'space');
        $this->evaluatedValues[spl_object_id(
            $syntax,
        )] = new SassArgumentList(keywords: ['if-true' => new SassNumber(
            5,
        )]);

        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new SpreadArgumentNode($syntax),
                new BooleanNode(true),
            ],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassNumber::class)
            ->and($result->value)->toBe(5);
    });

    it('keeps multi group css conditions intact when stripping raw parens', function () {
        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new BooleanNode(false),
                new StringNode('or'),
                new StringNode('(a) (b)'),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('if((a) (b): yes; else: no)');
    });

    it('normalizes nested legacy if functions inside conditions', function () {
        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [
                new FunctionNode('if', [
                    new BooleanNode(true),
                    new NumberNode(1),
                    new NumberNode(2),
                ]),
                new StringNode('yes'),
                new StringNode('no'),
            ],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('if(if(true, 1, 2): yes; else: no)');
    });

    it('normalizes logical operator functions inside inline if list conditions', function () {
        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new FunctionNode('not', [new BooleanNode(true)]),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('no');
    });

    it('merges interpolated function calls followed by empty groups', function () {
        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new ListNode([
                new StringNode('fn'),
                new ListNode(
                    [],
                    'space',
                    false,
                    1,
                ),
            ], 'space'), new StringNode('yes'), new StringNode('no')],
            $this->env,
        );

        expect($result)->toBeInstanceOf(SassString::class)
            ->and($result->value)->toBe('if(fn(): yes; else: no)');
    });

    it('evaluates legacy sass conditions merged into logical operators', function () {
        $logicAndResult = $this->evaluator->evaluateLogicalList(new ListNode([
            new FunctionNode('sass', [new BooleanNode(true)]),
            new StringNode('and'),
            new BooleanNode(true),
        ], 'space'), $this->env);

        $negatedResult = $this->evaluator->evaluateLogicalList(new ListNode([
            new StringNode('not'),
            new FunctionNode('sass', [new BooleanNode(true)]),
            new StringNode('step'),
        ], 'space'), $this->env);

        expect($logicAndResult)->toBeInstanceOf(SassBoolean::class)
            ->and($logicAndResult->value)->toBeTrue()
            ->and($negatedResult)->toEqual(
                new SassList([SassBoolean::fromBool(false), new SassString('step')]),
            );
    });

    it(
        'evaluates Sass condition data without treating the syntax wrapper as a CSS call',
        function () {
            $value     = new MapNode(isEmptyList: true);
            $condition = new FunctionNode('sass', [$value]);
            $selected  = new NumberNode(1);
            $skipped   = new NumberNode(2);
            $ready = new SassNumber(1);
            $this->evaluatedValues[spl_object_id($selected)] = $ready;

            $result = $this->evaluator->evaluateInlineIfFunction(
                'if',
                [$condition, $selected, $skipped],
                $this->env,
            );

            expect($result)->toBe($ready)
                ->and($this->evaluationCalls)->toBe([$value, $selected]);
        },
    );

    it('uses a ready sass condition supplied by a spread without reevaluation', function () {
        $syntax = new ListNode();
        $this->evaluatedValues[spl_object_id($syntax)] = new SassList([
            new SassCssFunction('sass', [SassBoolean::fromBool(false)]),
            new SassNumber(1),
            new SassNumber(2),
        ]);

        $result = $this->evaluator->evaluateInlineIfFunction(
            'if',
            [new SpreadArgumentNode($syntax)],
            $this->env,
        );

        expect($result)->toEqual(new SassNumber(2))
            ->and($this->evaluationCalls)->toBe([$syntax]);
    });
});
