<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\DeclarationValueEvaluator;
use Bugo\SCSS\Style;
use Bugo\SCSS\StylesheetParserInterface;
use Tests\Support\RuntimeFactory;

describe('DeclarationValueEvaluator', function () {
    it('reparses formatted declaration expressions conservatively', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();

        $unchanged = RuntimeFactory::createDeclarationValues($runtime)->tryEvaluateFormattedDeclarationExpression(
            'width',
            new NumberNode(3, 'px'),
            $env,
        );

        expect($unchanged)->toBeNull();
    });

    it('returns null when reparsing formatted declaration expressions fails or does not yield a declaration', function () {
        $badParser = new class implements ExpressionParserInterface, StylesheetParserInterface {
            public function parse(string $source, ParseOptions $options = new ParseOptions()): ParsedStylesheet
            {
                throw new SassErrorException('bad parse');
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                throw new SassErrorException('bad parse');
            }
        };

        $runtimeWithBadParser = RuntimeFactory::createRuntime(parser: $badParser);

        $nullFromException = RuntimeFactory::createDeclarationValues($runtimeWithBadParser)->tryEvaluateFormattedDeclarationExpression(
            'width',
            new StringNode('calc(1px / )'),
            new Environment(),
        );

        $nonDeclarationParser = new class implements ExpressionParserInterface, StylesheetParserInterface {
            public function parse(string $source, ParseOptions $options = new ParseOptions()): ParsedStylesheet
            {
                return new ParsedStylesheet(new RootNode([
                    new RuleNode('.__tmp__', [new StringNode('not-a-declaration')]),
                ]), $source);
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                return new StringNode($expr);
            }
        };

        $runtimeWithoutDeclaration = RuntimeFactory::createRuntime(parser: $nonDeclarationParser);

        $nullFromMissingDeclaration = RuntimeFactory::createDeclarationValues($runtimeWithoutDeclaration)->tryEvaluateFormattedDeclarationExpression(
            'width',
            new StringNode('calc(1px / 2px)'),
            new Environment(),
        );

        expect($nullFromException)->toBeNull()
            ->and($nullFromMissingDeclaration)->toBeNull();
    });

    it('returns null when reparsed formatted declarations do not start with a rule node', function () {
        $parser = new class implements ExpressionParserInterface, StylesheetParserInterface {
            public function parse(string $source, ParseOptions $options = new ParseOptions()): ParsedStylesheet
            {
                return new ParsedStylesheet(new RootNode([new StringNode('not-a-rule')]), $source);
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                return new StringNode($expr);
            }
        };

        $runtime = RuntimeFactory::createRuntime(parser: $parser);

        expect(RuntimeFactory::createDeclarationValues($runtime)->tryEvaluateFormattedDeclarationExpression(
            'width',
            new StringNode('(10px / 2)'),
            new Environment(),
        ))->toBeNull();
    });

    it('rebuilds compact slash declaration values when an item changes', function () {
        $runtime = RuntimeFactory::createRuntime();

        $env = new Environment();
        $env->getCurrentScope()->setVariable('ratio', new NumberNode(16, 'px'));

        $value = new ListNode([
            new VariableReferenceNode('ratio'),
            new StringNode('/'),
            new NumberNode(9, 'px'),
        ], 'space');

        $result = RuntimeFactory::createDeclarationValues($runtime)->evaluateDeclarationValue($value, 'font', $env);

        expect($result)->toBeInstanceOf(ListNode::class)
            ->and($result)->not->toBe($value);

        if (! $result instanceof ListNode) {
            throw new RuntimeException('Expected result to be ListNode.');
        }

        expect($result->items[0])->toBeInstanceOf(NumberNode::class)
            ->and($result->items[1])->toBeInstanceOf(StringNode::class);

        /** @var NumberNode $firstItem */
        $firstItem = $result->items[0];
        /** @var StringNode $secondItem */
        $secondItem = $result->items[1];

        expect($firstItem->value)->toBe(16)
            ->and($secondItem->value)->toBe('/');
    });

    it('re-evaluates formatted slash expressions into strict arithmetic results', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();

        $result = RuntimeFactory::createDeclarationValues($runtime)->tryEvaluateFormattedDeclarationExpression(
            'width',
            new StringNode('(10px / 2)'),
            $env,
        );

        expect($result)->toBeInstanceOf(NumberNode::class);

        if (! $result instanceof NumberNode) {
            throw new RuntimeException('Expected result to be NumberNode.');
        }

        expect($result->value)->toBe(5.0)
            ->and($result->unit)->toBe('px');
    });

    it('returns null when reparsed formatted declarations do not yield a declaration node', function () {
        $parser = new class implements ExpressionParserInterface, StylesheetParserInterface {
            public function parse(string $source, ParseOptions $options = new ParseOptions()): ParsedStylesheet
            {
                return new ParsedStylesheet(new RootNode([
                    new RuleNode('.__tmp__', [new StringNode('not-a-declaration')]),
                ]), $source);
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                return new StringNode($expr);
            }
        };

        $runtime = RuntimeFactory::createRuntime(parser: $parser);

        expect(RuntimeFactory::createDeclarationValues($runtime)->tryEvaluateFormattedDeclarationExpression(
            'width',
            new StringNode('(10px / 2)'),
            new Environment(),
        ))->toBeNull();
    });

    it('evaluates slash triples as division for non-compact declaration properties', function () {
        $runtime    = RuntimeFactory::createRuntime();
        $env        = new Environment();
        $slashValue = new ListNode(
            [new NumberNode(6, 'px'), new StringNode('/'), new NumberNode(2, 'px')],
            '/',
        );

        $result = RuntimeFactory::createDeclarationValues($runtime)->evaluateDeclarationValue($slashValue, 'padding', $env);

        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(3.0);
    });

    it('leaves multi slash chains with non numeric operands un-divided', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();

        $env->getCurrentScope()->setVariable('x', new StringNode('red'));

        $chain = new ListNode(
            [
                new VariableReferenceNode('x'),
                new StringNode('/'),
                new NumberNode(1),
                new StringNode('/'),
                new NumberNode(3),
                new StringNode('/'),
                new NumberNode(5),
            ],
            'space',
        );

        $result = RuntimeFactory::createDeclarationValues($runtime)->evaluateDeclarationValue($chain, 'flex', $env);

        expect($result)->toBeInstanceOf(ListNode::class)
            ->and($result->items[0])->toBeInstanceOf(StringNode::class)
            ->and($result->items[0]->value)->toContain('red');
    });
});

describe('DeclarationValueEvaluator with explicit ports', function () {
    beforeEach(function () {
        $this->env           = new Environment();
        $this->parser        = mock(ExpressionParserInterface::class);
        $this->evaluation    = mock(AstValueEvaluatorInterface::class);
        $this->slashDivision = mock(AstValueEvaluatorInterface::class);
        $this->formatter     = mock(AstValueFormatterInterface::class);
        $this->arithmetic    = new ArithmeticEvaluator();
        $this->declarations  = new DeclarationValueEvaluator(
            Style::EXPANDED,
            $this->parser,
            $this->evaluation,
            $this->arithmetic,
            $this->slashDivision,
            $this->formatter,
        );
    });

    it('preserves compact-property slash values through the ordinary evaluator', function (string $property) {
        $source   = new ListNode([new NumberNode(16), new StringNode('/'), new NumberNode(9)], 'space');
        $resolved = new ListNode($source->items, 'space', isComputed: true);

        $this->evaluation->shouldReceive('evaluate')->once()->with($source, $this->env)->andReturn($resolved);
        $this->slashDivision->shouldNotReceive('evaluate');

        expect($this->declarations->evaluateDeclarationValue($source, $property, $this->env))->toBe($resolved)
            ->and($this->declarations->normalizeDeclarationSlashSpacing($property, '16 / 9'))->toBe('16/9');
    })->with(['font', 'FONT', 'aspect-ratio']);

    it('routes computed triples to division and leaves literal triples with ordinary evaluation', function () {
        $computed = new ListNode([new NumberNode(6, 'px', false), new StringNode('/'), new NumberNode(2)], 'space');
        $literal  = new ListNode([new NumberNode(6, 'px'), new StringNode('/'), new NumberNode(2)], 'space');
        $result   = new NumberNode(3, 'px', false);

        $this->slashDivision->shouldReceive('evaluate')->once()->with($computed, $this->env)->andReturn($result);
        $this->evaluation->shouldReceive('evaluate')->once()->with($literal, $this->env)->andReturn($literal);

        expect($this->declarations->evaluateDeclarationValue($computed, 'width', $this->env))->toBe($result)
            ->and($this->declarations->evaluateDeclarationValue($literal, 'width', $this->env))->toBe($literal)
            ->and($this->declarations->normalizeDeclarationSlashSpacing('width', '6px / 2'))->toBe('6px / 2');
    });

    it('evaluates parenthesized slash chains left to right in the original environment', function () {
        $first  = new NumberNode(64, 'px');
        $second = new NumberNode(2);
        $third  = new NumberNode(4);
        $chain  = new ListNode([$first, new StringNode('/'), $second, new StringNode('/'), $third], 'space', parenthesized: 1);

        foreach ([$first, $second, $third] as $operand) {
            $this->evaluation->shouldReceive('evaluate')->once()->with($operand, $this->env)->andReturn($operand);
        }

        $this->slashDivision->shouldNotReceive('evaluate');

        $result = $this->declarations->evaluateDeclarationValue($chain, 'width', $this->env);

        expect($result)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $result */
        expect($result->value)->toBe(8.0)
            ->and($result->unit)->toBe('px');
    });

    it('keeps calculations, color calls, and compact properties out of the reparse operation', function () {
        $this->parser->shouldNotReceive('parseInlineExpression');
        $this->formatter->shouldNotReceive('format');
        $this->evaluation->shouldNotReceive('evaluate');

        foreach ([new FunctionNode('calc'), new FunctionNode('rgb'), new FunctionNode('color')] as $node) {
            $formatted = 'original cache';

            expect($this->declarations->tryEvaluateFormattedDeclarationExpression('width', $node, $this->env, $formatted))
                ->toBeNull()->and($formatted)->toBe('original cache');
        }

        foreach (['font', 'aspect-ratio'] as $property) {
            $formatted = 'original cache';

            expect($this->declarations->tryEvaluateFormattedDeclarationExpression($property, new NumberNode(3), $this->env, $formatted))
                ->toBeNull()->and($formatted)->toBe('original cache');
        }
    });

    it('returns a reusable formatted value without reparsing plain CSS', function () {
        $value = new NumberNode(3, 'px');

        $this->formatter->shouldReceive('format')->once()->with($value, $this->env)->andReturn('3px');
        $this->parser->shouldNotReceive('parseInlineExpression');
        $this->evaluation->shouldNotReceive('evaluate');

        $formatted = null;

        expect($this->declarations->tryEvaluateFormattedDeclarationExpression('width', $value, $this->env, $formatted))
            ->toBeNull()->and($formatted)->toBe('3px');
    });

    it('formats once and evaluates the reparsed node through the ordinary port', function () {
        $original = new NumberNode(12, 'px');
        $parsed   = new ListNode([new NumberNode(12, 'px'), new StringNode('/'), new NumberNode(3)], 'space', parenthesized: 1);
        $result   = new NumberNode(4, 'px', false);

        $this->formatter->shouldReceive('format')->once()->with($original, $this->env)->andReturn('(12px / 3)');
        $this->parser->shouldReceive('parseInlineExpression')->once()->with('(12px / 3)')->andReturn($parsed);
        $this->evaluation->shouldReceive('evaluate')->once()->with($parsed, $this->env)->andReturn($result);
        $this->slashDivision->shouldNotReceive('evaluate');

        $formatted = null;

        expect($this->declarations->tryEvaluateFormattedDeclarationExpression('width', $original, $this->env, $formatted))
            ->toBe($result)->and($formatted)->toBe('(12px / 3)');
    });

    it('keeps the formatted cache when the optional reparse rejects the CSS value', function (Throwable $failure) {
        $original = new NumberNode(12);

        $this->formatter->shouldReceive('format')->once()->with($original, $this->env)->andReturn('(12 / invalid)');
        $this->parser->shouldReceive('parseInlineExpression')->once()->with('(12 / invalid)')->andThrow($failure);
        $this->evaluation->shouldNotReceive('evaluate');

        $formatted = null;

        expect($this->declarations->tryEvaluateFormattedDeclarationExpression('width', $original, $this->env, $formatted))
            ->toBeNull()->and($formatted)->toBe('(12 / invalid)');
    })->with([
        'Sass error'          => [new SassErrorException('Invalid formatted expression.')],
        'Sass argument error' => [new class ('Invalid formatted expression.') extends SassArgumentException {}],
    ]);

    it('preserves node identity when re-evaluation returns the original value', function () {
        $original = new NumberNode(4);

        $this->formatter->shouldReceive('format')->once()->with($original, $this->env)->andReturn('(12 / 3)');
        $this->parser->shouldReceive('parseInlineExpression')->once()->with('(12 / 3)')->andReturn($original);
        $this->evaluation->shouldReceive('evaluate')->once()->with($original, $this->env)->andReturn($original);

        $formatted = null;

        expect($this->declarations->tryEvaluateFormattedDeclarationExpression('width', $original, $this->env, $formatted))
            ->toBeNull()->and($formatted)->toBe('(12 / 3)');
    });

    it('propagates unexpected parser failures instead of treating them as CSS fallback', function () {
        $original = new NumberNode(12);

        $this->formatter->shouldReceive('format')->once()->with($original, $this->env)->andReturn('(12 / 3)');
        $this->parser->shouldReceive('parseInlineExpression')->once()->andThrow(new RuntimeException('Broken parser port.'));
        $this->evaluation->shouldNotReceive('evaluate');

        expect(fn() => $this->declarations->tryEvaluateFormattedDeclarationExpression('width', $original, $this->env))
            ->toThrow(RuntimeException::class, 'Broken parser port.');
    });

    it('uses the explicit output style and excludes custom properties from named-color compression', function () {
        $compressed = new DeclarationValueEvaluator(
            Style::COMPRESSED,
            $this->parser,
            $this->evaluation,
            $this->arithmetic,
            $this->slashDivision,
            $this->formatter,
        );

        expect($this->declarations->shouldCompressNamedColorForProperty('color'))->toBeFalse()
            ->and($compressed->shouldCompressNamedColorForProperty('color'))->toBeTrue()
            ->and($compressed->shouldCompressNamedColorForProperty('--color'))->toBeFalse();
    });

    it('keeps resolved CSS calls outside formatted expression reparsing', function () {
        $runtime   = RuntimeFactory::createRuntime();
        $value     = new ResolvedCssFunction('custom', [new StringNode('null')]);
        $formatted = null;
        $snapshot  = serialize($value);

        expect(RuntimeFactory::createDeclarationValues($runtime)->tryEvaluateFormattedDeclarationExpression('value', $value, new Environment(), $formatted))
            ->toBeNull()->and($formatted)->toBeNull()->and(serialize($value))->toBe($snapshot);
    });
});
