<?php

declare(strict_types=1);

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueFormatter;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;

function createAstValueFormatter(
    ?ValueEvaluatorInterface $evaluation = null,
    Style $style = Style::EXPANDED,
): AstValueFormatter {
    return new AstValueFormatter(
        new ValueFactory(),
        new Serializer(),
        $style,
        new VariableResolver($evaluation ?? new class implements ValueEvaluatorInterface {
            public function evaluate(
                AstNode $node,
                Environment $env,
                EvaluationOptions $options,
            ): SassValue {
                return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
            }
        }),
        new ValueSerializer(),
    );
}

describe('AstValueFormatter', function () {
    beforeEach(function () {
        $this->env = new Environment();
    });

    it('formats prepared values without requesting evaluation', function () {
        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldNotReceive('evaluate');

        $formatter = createAstValueFormatter($evaluation);
        $list      = new ListNode(
            [
                new NumberNode(1, 'px'),
                new NumberNode(2, 'px'),
            ],
            'comma',
            true,
        );

        expect($formatter->format($list, $this->env))->toBe('[1px, 2px]');
    });

    it('evaluates a raw variable expression before formatting its result', function () {
        $source   = new FunctionNode('double', [new NumberNode(2, 'px')]);
        $resolved = new SassNumber(4, 'px');

        $this->env->getCurrentScope()->setVariableExpression('width', $source);

        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with(
            $source,
            $this->env,
            EvaluationOptions::default(),
        )->andReturn($resolved);

        $formatter = createAstValueFormatter($evaluation);

        expect($formatter->format(new VariableReferenceNode('width'), $this->env))->toBe('4px');
    });

    it('formats variable references parent selectors and named arguments', function () {
        $formatter = createAstValueFormatter();
        $env       = new Environment();
        $scope     = $env->getCurrentScope();

        $scope->setVariable('value', new SassString('resolved'));
        $scope->ruleExecutionState()->setParentSelector('.parent');

        expect($formatter->format(new VariableReferenceNode('value'), $env))->toBe('resolved')
            ->and($formatter->format(new StringNode('&'), $env))->toBe('.parent')
            ->and($formatter->format(
                new NamedArgumentNode('tone', new StringNode('red')),
                $env,
            ))->toBe('$tone: red');
    });

    it('falls back to plain string formatting when no parent selector is set', function () {
        $formatter = createAstValueFormatter();
        $env       = new Environment();

        expect($formatter->format(new StringNode('&'), $env))->toBe('&');
    });

    it('formats unsupported ast nodes as an empty string', function () {
        $formatter = createAstValueFormatter();
        $env       = new Environment();
        $node      = new class extends AstNode {};

        expect($formatter->format($node, $env))->toBe('');
    });

    it('formats boolean and map literals while omitting nulls from raw lists', function () {
        $formatter = createAstValueFormatter();
        $this->env->getCurrentScope()->setVariable('missing', SassNull::instance());
        $items = [new BooleanNode(true), new NullNode(), new NumberNode(1.25, 'px')];

        expect($formatter->format(new VariableReferenceNode('missing'), $this->env))->toBe('')
            ->and($formatter->format(new NullNode(), $this->env))->toBe('')
            ->and($formatter->format(new ArgumentListNode($items, 'comma'), $this->env))->toBe(
                'true, 1.25px',
            )
            ->and($formatter->format(new MapNode([
                new MapPair(new StringNode('a'), new NumberNode(2)),
            ]), $this->env), )
            ->toBe('(a: 2)');
    });

    it('formats nested bracketed and slash lists without using evaluation', function () {
        $formatter = createAstValueFormatter();
        $ratio = new ListNode([new NumberNode(16), new StringNode('/'), new NumberNode(9)]);
        $options = new ListNode(
            [
                new StringNode('grid'),
                new StringNode('auto'),
            ],
            'comma',
            true,
        );
        $size = new ListNode([new NumberNode(1, 'px'), new NumberNode(2, 'px')]);
        $input = new ListNode([
            $ratio,
            new ListNode([], bracketed: true),
            new ListNode(),
            $options,
            $size,
        ]);

        expect($formatter->format($ratio, $this->env))->toBe('16/9')
            ->and($formatter->format($input, $this->env))->toBe('16/9 [] [grid, auto] 1px 2px');
    });

    it('formats raw RGB functions through the requested output style', function () {
        $node = new FunctionNode('rgb', [
            new NumberNode(255),
            new NumberNode(0),
            new NumberNode(0),
        ]);

        expect(createAstValueFormatter()->format($node, $this->env))->toBe('rgb(255, 0, 0)')
            ->and(
                createAstValueFormatter(style: Style::COMPRESSED)->format($node, $this->env),
            )->toBe(
                '#f00',
            );
    });

    it(
        'preserves the parsed grouping of a single CSS calculation operand',
        function (AstNode $argument, string $css) {
            expect(createAstValueFormatter()->format(
                new FunctionNode('calc', [$argument]),
                $this->env,
            ), )->toBe($css);
        },
    )->with([
        [new NumberNode(
            2,
            'px',
            parenthesized: 1,
        ), 'calc((2px))'],
        [
            new FunctionNode(
                'var',
                [new StringNode('--number')],
                parenthesized: 2,
            ),
            'calc(((var(--number))))',
        ],
        [new ListNode([new NumberNode(2, 'px')], parenthesized: 1), 'calc((2px))'],
        [new StringNode('10px + var(--width)'), 'calc((10px + var(--width)))'],
        [new StringNode('infinity'), 'calc(infinity)'],
        [new NumberNode(2, 'px'), 'calc(2px)'],
    ]);

    it(
        'keeps grouping when precedence requires it in a raw CSS calculation',
        function (string $operator, bool $atEnd, string $css) {
            $left = new ListNode([
                new NumberNode(4),
                new StringNode('+'),
                new NumberNode(2),
            ], parenthesized: 1);
            $right = new NumberNode(3);
            $items = $atEnd ? [$right, new StringNode($operator), $left] : [
                $left,
                new StringNode($operator),
                $right,
            ];

            expect(createAstValueFormatter()->format(new FunctionNode('calc', [
                new ListNode($items),
            ]), $this->env), )->toBe($css);
        },
    )->with([
        ['/', false, 'calc((4 + 2) / 3)'],
        ['*', true, 'calc(3 * (4 + 2))'],
        ['+', true, 'calc(3 + 4 + 2)'],
        ['-', true, 'calc(3 - (4 + 2))'],
    ]);

    it('keeps explicitly grouped numbers in raw calc lists', function () {
        $list = new ListNode([
            new NumberNode(
                2,
                'px',
                parenthesized: 1,
            ),
            new StringNode('+'),
            new NumberNode(3, 'px'),
        ]);

        expect(
            createAstValueFormatter()->format(new FunctionNode('calc', [$list]), $this->env),
        )->toBe(
            'calc((2px) + 3px)',
        );
    });

    it('formats non-finite calc operands without a nested calc wrapper', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new FunctionNode('var', [new StringNode('--c')]),
            new StringNode('+'),
            new NumberNode(INF, '%'),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc(var(--c) + infinity * 1%)');
    });

    it('wraps nested calc lists with grouping markers in parentheses', function () {
        $formatter = createAstValueFormatter();

        $nested = new FunctionNode('calc', [
            new ListNode([new NumberNode(1), new StringNode('+'), new NumberNode(2)], 'space'),
        ]);

        $argument = new ListNode([$nested], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc((1 + 2))');
    });

    it('keeps parentheses around operator-free calc sub lists', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new ListNode(
                [new NumberNode(1), new NumberNode(2)],
                'space',
                false,
                1,
            ),
            new StringNode('+'),
            new NumberNode(3),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc((1 2) + 3)');
    });

    it(
        'strips redundant parentheses from calc sub lists without adjacent operators',
        function () {
            $formatter = createAstValueFormatter();

            $argument = new ListNode([
                new ListNode(
                    [
                        new NumberNode(1),
                        new StringNode('+'),
                        new NumberNode(2),
                    ],
                    'space',
                    false,
                    1,
                ),
                new NumberNode(3),
            ], 'space');

            expect($formatter->format(
                new FunctionNode('calc', [$argument]),
                $this->env,
            ))->toBe('calc(1 + 2 3)');
        },
    );

    it('keeps parentheses around single-item calc sub lists in operator context', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new ListNode(
                [new NumberNode(1)],
                'space',
                false,
                1,
            ),
            new StringNode('+'),
            new NumberNode(3),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc((1) + 3)');
    });

    it('retains arithmetic separators that are not legacy slash chains', function () {
        $formatter = createAstValueFormatter();
        $list = new ListNode([new NumberNode(2), new StringNode('+'), new NumberNode(3)]);

        expect($formatter->format($list, $this->env))->toBe('2 + 3')
            ->and($formatter->format(new FunctionNode('calc', [$list]), $this->env))->toBe(
                'calc(2 + 3)',
            )
            ->and($formatter->format(new FunctionNode('max', [
                new NumberNode(1),
                new NumberNode(2),
            ]), $this->env), )
            ->toBe('max(1, 2)');
    });

    it('projects a lossless raw HSL color to hex in compressed output', function () {
        $raw = new FunctionNode('hsl', [
            new NumberNode(0),
            new NumberNode(100, '%'),
            new NumberNode(50, '%'),
        ]);

        expect(
            createAstValueFormatter(style: Style::COMPRESSED)->format($raw, $this->env),
        )->toBe(
            '#ff0000',
        );
    });
});
