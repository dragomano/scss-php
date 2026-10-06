<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\StylesheetParserInterface;
use Tests\Support\RuntimeFactory;

describe('Condition', function () {
    beforeEach(function () {
        $this->ctx       = new CompilerContext();
        $this->runtime   = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->condition = $this->runtime->condition();
        $this->env       = new Environment();
    });

    it('evaluates boolean expressions and compares values', function () {
        expect($this->condition->evaluate('1 < 2 and 3 > 1', $this->env))->toBeTrue()
            ->and($this->condition->compare(new NumberNode(2), '>=', new NumberNode(1), $this->env))->toBeTrue()
            ->and($this->condition->isTruthy($this->ctx->valueFactory->createBooleanNode(false)))->toBeFalse();
    });

    it('caches top level operator splits', function () {
        $first  = $this->condition->splitTopLevelByOperator('a and (b and c)', 'and');
        $second = $this->condition->splitTopLevelByOperator('a and (b and c)', 'and');

        expect($first)->toBe(['a', '(b and c)'])
            ->and($second)->toBe($first);
    });

    it('reuses normalized cached conditions and handles empty or wrapped inputs', function () {
        $this->ctx->session()->conditionCacheState->parsed['1 < 2'] = [
            'type'     => 'comparison',
            'left'     => '1',
            'operator' => '<',
            'right'    => '2',
        ];

        expect($this->condition->evaluate(' 1 < 2 ', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->parsed[' 1 < 2 ']['type'])->toBe('comparison')
            ->and($this->ctx->session()->conditionCacheState->parsed[' 1 < 2 ']['left'])->toBe('1')
            ->and($this->ctx->session()->conditionCacheState->parsed[' 1 < 2 '])->toBe($this->ctx->session()->conditionCacheState->parsed['1 < 2'])
            ->and($this->condition->evaluate('   ', $this->env))->toBeFalse()
            ->and($this->ctx->session()->conditionCacheState->parsed[''])->toBe(['type' => 'empty'])
            ->and($this->condition->evaluate('(1 < 2)', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->parsed['(1 < 2)']['type'])->toBe('comparison');
    });

    it('parses top-level or conditions and falls back to leaf values when operators stay nested', function () {
        expect($this->condition->evaluate('1 < 0 or 2 < 3', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->parsed['1 < 0 or 2 < 3']['type'])->toBe('or')
            ->and($this->ctx->session()->conditionCacheState->parsed['1 < 0 or 2 < 3']['items'])->toHaveCount(2)
            ->and($this->condition->evaluate('fn(1 or 2)', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->parsed['fn(1 or 2)'])->toBe([
                'type' => 'value',
                'raw'  => 'fn(1 or 2)',
            ]);
    });

    it('evaluates parsed empty and or conditions defensively', function () {
        expect($this->condition->evaluate('', $this->env))->toBeFalse()
            ->and($this->condition->evaluate('() or ()', $this->env))->toBeFalse()
            ->and($this->condition->evaluate('() or 1', $this->env))->toBeTrue();
    });

    it('compares booleans colors lists maps and function identities for equality', function () {
        $trueNode       = $this->ctx->valueFactory->createBooleanNode(true);
        $falseNode      = $this->ctx->valueFactory->createBooleanNode(false);
        $sharedFunction = new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]);

        expect($this->condition->compare($trueNode, '==', $trueNode, $this->env))->toBeTrue()
            ->and($this->condition->compare($trueNode, '==', $falseNode, $this->env))->toBeFalse()
            ->and($this->condition->compare(new ColorNode('#ABC'), '==', new ColorNode('#abc'), $this->env))->toBeTrue()
            ->and($this->condition->compare(
                new ListNode([new StringNode('a'), new NumberNode(1)], 'space'),
                '==',
                new ListNode([new StringNode('a'), new NumberNode(1)], 'space'),
                $this->env,
            ))->toBeTrue()
            ->and($this->condition->compare(
                new ListNode([new StringNode('a')], 'space', true),
                '==',
                new ListNode([new StringNode('a')], 'space', false),
                $this->env,
            ))->toBeFalse()
            ->and($this->condition->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                $this->env,
            ))->toBeTrue()
            ->and($this->condition->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(2))]),
                $this->env,
            ))->toBeFalse()
            ->and($this->condition->compare($sharedFunction, '==', $sharedFunction, $this->env))->toBeTrue()
            ->and($this->condition->compare(
                new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]),
                '==',
                new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]),
                $this->env,
            ))->toBeTrue()
            ->and($this->condition->compare(
                new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]),
                '==',
                new FunctionNode('rgb', [new NumberNode(0), new NumberNode(0), new NumberNode(255)]),
                $this->env,
            ))->toBeFalse();
    });

    it('compares numbers with unit guards and conversions', function () {
        expect($this->condition->compare(new NumberNode(1, 'px'), '==', new NumberNode(1), $this->env))->toBeFalse()
            ->and($this->condition->compare(new NumberNode(1, 'px'), '==', new NumberNode(1, 'deg'), $this->env))->toBeFalse()
            ->and($this->condition->compare(new NumberNode(2), '>', new NumberNode(1), $this->env))->toBeTrue()
            ->and($this->condition->compare(new NumberNode(10, 'mm'), '==', new NumberNode(1, 'cm'), $this->env))->toBeTrue()
            ->and(fn() => $this->condition->compare(new NumberNode(1, 'px'), '>', new NumberNode(1, 'deg'), $this->env))
            ->toThrow(IncompatibleUnitsException::class);
    });

    it('compares scalar values and normalizes numeric precision', function () {
        expect($this->condition->compare(new StringNode('b'), '>', new StringNode('a'), $this->env))->toBeTrue()
            ->and($this->condition->compare(new StringNode('a'), '<', new StringNode('b'), $this->env))->toBeTrue()
            ->and($this->condition->compare(new StringNode('same'), '==', new StringNode('same'), $this->env))->toBeTrue()
            ->and($this->condition->compare(new StringNode('same'), '!=', new StringNode('same'), $this->env))->toBeFalse()
            // Numbers within 1e-11 fuzzy-equal range (differ by 4e-12 < 5e-12): equal
            ->and($this->condition->compare(new NumberNode(1.000000000004), '==', new NumberNode(1.0), $this->env))->toBeTrue()
            // Numbers outside 1e-11 range (differ by 4e-11): not equal per spec
            ->and($this->condition->compare(new NumberNode(1.12345678906), '==', new NumberNode(1.1234567891), $this->env))->toBeFalse();
    });

    it('returns false for list and map mismatches at each comparison guard', function () {
        expect($this->condition->compare(
            new ListNode([new StringNode('a')], 'space'),
            '==',
            new ListNode([new StringNode('a')], 'comma'),
            $this->env,
        ))->toBeFalse()
            ->and($this->condition->compare(
                new ListNode([new StringNode('a')], 'space'),
                '==',
                new ListNode([new StringNode('a'), new StringNode('b')], 'space'),
                $this->env,
            ))->toBeFalse()
            ->and($this->condition->compare(
                new ListNode([new StringNode('a')], 'space'),
                '==',
                new ListNode([new StringNode('b')], 'space'),
                $this->env,
            ))->toBeFalse()
            ->and($this->condition->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([
                    new MapPair(new StringNode('a'), new NumberNode(1)),
                    new MapPair(new StringNode('b'), new NumberNode(2)),
                ]),
                $this->env,
            ))->toBeFalse()
            ->and($this->condition->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([new MapPair(new StringNode('b'), new NumberNode(1))]),
                $this->env,
            ))->toBeFalse();
    });

    it('handles numeric inequality branches for incompatible and compatible values', function () {
        expect($this->condition->compare(new NumberNode(1, 'px'), '!=', new NumberNode(1, 'deg'), $this->env))->toBeTrue()
            ->and($this->condition->compare(new NumberNode(2), '==', new NumberNode(2), $this->env))->toBeTrue()
            ->and($this->condition->compare(new NumberNode(2), '!=', new NumberNode(2), $this->env))->toBeFalse();
    });

    it('resolves literal values and caches split comparisons', function () {
        $this->ctx->session()->conditionCacheState->comparison['foo >= bar'] = ['foo', '>=', 'bar'];

        expect($this->condition->evaluate('#AbCd', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['#AbCd'])->toBeInstanceOf(ColorNode::class)
            ->and($this->ctx->session()->conditionCacheState->literalValue['#AbCd']->value)->toBe('#AbCd')
            ->and($this->condition->evaluate('foo >= bar', $this->env))->toBeTrue()
            ->and($this->condition->evaluate('foo >= bar', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->comparison['foo >= bar'])->toBe(['foo', '>=', 'bar']);
    });

    it('ignores incomplete comparison operands and caches the miss', function () {
        expect($this->condition->evaluate('>= 10', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->comparison['>= 10'])->toBeNull();
    });

    it('handles number and color literal edge cases', function () {
        $this->ctx->session()->conditionCacheState->parsed['cached-empty'] = [
            'type' => 'value',
            'raw'  => '',
        ];

        expect($this->condition->evaluate('+', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['+'])->toBeInstanceOf(StringNode::class)
            ->and($this->condition->evaluate('1.25em', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['1.25em'])->toBeInstanceOf(NumberNode::class)
            ->and($this->ctx->session()->conditionCacheState->literalValue['1.25em']->value)->toBe(1.25)
            ->and($this->ctx->session()->conditionCacheState->literalValue['1.25em']->unit)->toBe('em')
            ->and($this->condition->evaluate('cached-empty', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue[''])->toBeInstanceOf(StringNode::class)
            ->and($this->ctx->session()->conditionCacheState->literalValue['']->value)->toBe('')
            ->and($this->condition->evaluate('1px2', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['1px2'])->toBeInstanceOf(StringNode::class)
            ->and($this->condition->evaluate('#abcd', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['#abcd'])->toBeInstanceOf(ColorNode::class)
            ->and($this->condition->evaluate('#12', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['#12'])->toBeInstanceOf(StringNode::class)
            ->and($this->condition->evaluate('#xyz', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue['#xyz'])->toBeInstanceOf(StringNode::class);
    });

    it('resolves parsed function-like values and falls back when reparsing does not yield a declaration', function () {
        expect($this->condition->evaluate('calc(1px + 2px) == 3px', $this->env))->toBeTrue();

        $parser = new class implements ExpressionParserInterface, StylesheetParserInterface {
            public function parse(string $source, ParseOptions $options = new ParseOptions()): RootNode
            {
                return new RootNode([new StringNode('not-a-rule')]);
            }

            public function parseInlineExpression(string $expr, ParseOptions $options = new ParseOptions()): AstNode
            {
                return new StringNode($expr);
            }
        };

        $ctx       = new CompilerContext();
        $runtime   = RuntimeFactory::createRuntime(context: $ctx, parser: $parser);
        $condition = $runtime->condition();
        $env       = new Environment();

        expect($condition->evaluate('func(test)', $env))->toBeTrue()
            ->and($ctx->session()->conditionCacheState->literalValue['func(test)'])->toBeInstanceOf(StringNode::class)
            ->and($ctx->session()->conditionCacheState->literalValue['func(test)']->value)->toBe('func(test)');
    });

    it('falls back to raw color comparison when colors cannot be parsed', function () {
        expect($this->condition->compare(
            new ColorNode('not-a-color'),
            '==',
            new ColorNode('not-a-color'),
            $this->env,
        ))->toBeTrue()
            ->and($this->condition->compare(
                new ColorNode('not-a-color'),
                '==',
                new ColorNode('different'),
                $this->env,
            ))->toBeFalse();
    });

    it('returns false when function nodes have different names', function () {
        expect($this->condition->compare(
            new FunctionNode('rgb', [new NumberNode(1)]),
            '==',
            new FunctionNode('hsl', [new NumberNode(1)]),
            $this->env,
        ))->toBeFalse();
    });

    it('detects direct none channel arguments on function nodes', function () {
        expect($this->condition->compare(
            new FunctionNode('rgb', [new NumberNode(1), new StringNode('none'), new NumberNode(3)]),
            '==',
            new FunctionNode('rgb', [new NumberNode(1), new NumberNode(0), new NumberNode(3)]),
            $this->env,
        ))->toBeFalse();
    });

    it('treats powerless missing channels as insignificant during cross type equality', function () {
        $hueNone = new FunctionNode('hsl', [new ListNode([
            new NumberNode(120),
            new StringNode('none'),
            new NumberNode(0),
        ], 'space')]);

        $lightnessNone = new FunctionNode('hsl', [new ListNode([
            new NumberNode(120),
            new NumberNode(0),
            new StringNode('none'),
        ], 'space')]);

        $nonChannelNone = new FunctionNode('hsl', [new ListNode([
            new NumberNode(120),
            new NumberNode(0),
            new NumberNode(0),
            new StringNode('none'),
        ], 'space')]);

        expect($this->condition->compare($hueNone, '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->condition->compare($lightnessNone, '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->condition->compare($nonChannelNone, '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->condition->compare(new FunctionNode('hwb', [new ListNode([
                new StringNode('none'),
                new NumberNode(60),
                new NumberNode(40),
            ], 'space')]), '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->condition->compare(new FunctionNode('hwb', [new ListNode([
                new StringNode('none'),
                new NumberNode(60),
                new NumberNode(40),
                new StringNode('none'),
            ], 'space')]), '==', new ColorNode('red'), $this->env))->toBeFalse();
    });

    it('handles null channel values during missing channel checks', function () {
        $hueNone = new FunctionNode('hsl', [new ListNode([
            new StringNode('none'),
            new StringNode('sat'),
            new NumberNode(50),
        ], 'comma')]);

        expect($this->condition->compare($hueNone, '==', new ColorNode('red'), $this->env))->toBeFalse();
    });

    it('returns false when function or mixin references differ by lock state', function () {
        $definition = new CallableDefinition([], [], new Scope(), 1);

        expect($this->condition->compare(
            new FunctionReference('a', lockedDefinition: $definition),
            '==',
            new FunctionReference('a'),
            $this->env,
        ))->toBeFalse()
            ->and($this->condition->compare(
                new MixinReference('a', $definition),
                '==',
                new MixinReference('a'),
                $this->env,
            ))->toBeFalse();
    });

    it('compares non numeric values with inclusive operators', function () {
        expect($this->condition->compare(new StringNode('a'), '<=', new StringNode('b'), $this->env))->toBeTrue();
    });
});
