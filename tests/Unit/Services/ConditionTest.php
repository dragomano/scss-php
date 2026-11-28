<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\StylesheetParserInterface;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Condition', function () {
    beforeEach(function () {
        $this->ctx       = new CompilerContext();
        $this->runtime   = RuntimeFactory::createRuntime(context: $this->ctx);
        $this->condition = $this->runtime->condition();
        $this->env       = new Environment();
    });

    it('evaluates boolean expressions', function () {
        expect($this->condition->evaluate('1 < 2 and 3 > 1', $this->env))->toBeTrue();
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
            ->and($this->ctx->session()->conditionCacheState->parsed[' 1 < 2 ']['type'])->toBe(
                'comparison',
            )
            ->and($this->ctx->session()->conditionCacheState->parsed[' 1 < 2 ']['left'])->toBe(
                '1',
            )
            ->and($this->ctx->session()->conditionCacheState->parsed[' 1 < 2 '])->toBe(
                $this->ctx->session()->conditionCacheState->parsed['1 < 2'],
            )
            ->and($this->condition->evaluate('   ', $this->env))->toBeFalse()
            ->and($this->ctx->session()->conditionCacheState->parsed[''])->toBe(
                ['type' => 'empty'],
            )
            ->and($this->condition->evaluate('(1 < 2)', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->parsed['(1 < 2)']['type'])->toBe(
                'comparison',
            );
    });

    it(
        'parses top-level or conditions and falls back to leaf values when operators stay nested',
        function () {
            expect($this->condition->evaluate('1 < 0 or 2 < 3', $this->env))->toBeTrue()
                ->and(
                    $this->ctx->session()->conditionCacheState->parsed['1 < 0 or 2 < 3']['type'],
                )->toBe(
                    'or',
                )
                ->and(
                    $this->ctx->session()->conditionCacheState->parsed['1 < 0 or 2 < 3']['items'],
                )->toHaveCount(
                    2,
                )
                ->and($this->condition->evaluate('fn(1 or 2)', $this->env))->toBeTrue()
                ->and($this->ctx->session()->conditionCacheState->parsed['fn(1 or 2)'])->toBe([
                    'type' => 'value',
                    'raw'  => 'fn(1 or 2)',
                    'text' => 'fn(1 or 2)',
                ]);
        },
    );

    it('evaluates parsed empty and or conditions defensively', function () {
        expect($this->condition->evaluate('', $this->env))->toBeFalse()
            ->and($this->condition->evaluate('() or ()', $this->env))->toBeFalse()
            ->and($this->condition->evaluate('() or 1', $this->env))->toBeTrue();
    });

    it('resolves literal values and caches split comparisons', function () {
        $this->ctx->session()->conditionCacheState->comparison['foo >= bar'] = [
            'foo',
            '>=',
            'bar',
        ];

        expect($this->condition->evaluate('#AbCd', $this->env))->toBeTrue()
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['#AbCd'],
            )->toBeInstanceOf(
                SassColor::class,
            )
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['#AbCd']->representation,
            )->toBe(
                '#AbCd',
            )
            ->and($this->condition->evaluate('foo >= bar', $this->env))->toBeTrue()
            ->and($this->condition->evaluate('foo >= bar', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->comparison['foo >= bar'])->toBe(
                ['foo', '>=', 'bar'],
            );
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
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['+'],
            )->toBeInstanceOf(
                SassString::class,
            )
            ->and($this->condition->evaluate('1.25em', $this->env))->toBeTrue()
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['1.25em'],
            )->toBeInstanceOf(
                SassNumber::class,
            )
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['1.25em']->value,
            )->toBe(
                1.25,
            )
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['1.25em']->unit,
            )->toBe(
                'em',
            )
            ->and($this->condition->evaluate('cached-empty', $this->env))->toBeTrue()
            ->and($this->ctx->session()->conditionCacheState->literalValue[''])->toBeInstanceOf(
                SassString::class,
            )
            ->and($this->ctx->session()->conditionCacheState->literalValue['']->value)->toBe('')
            ->and($this->condition->evaluate('1px2', $this->env))->toBeTrue()
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['1px2'],
            )->toBeInstanceOf(
                SassString::class,
            )
            ->and($this->condition->evaluate('#abcd', $this->env))->toBeTrue()
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['#abcd'],
            )->toBeInstanceOf(
                SassColor::class,
            )
            ->and($this->condition->evaluate('#12', $this->env))->toBeTrue()
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['#12'],
            )->toBeInstanceOf(
                SassString::class,
            )
            ->and($this->condition->evaluate('#xyz', $this->env))->toBeTrue()
            ->and(
                $this->ctx->session()->conditionCacheState->literalValue['#xyz'],
            )->toBeInstanceOf(
                SassString::class,
            );
    });

    it(
        'resolves parsed function-like values and falls back when reparsing does not yield a declaration',
        function () {
            expect($this->condition->evaluate(
                'calc(1px + 2px) == 3px',
                $this->env,
                line: 9,
            ), )->toBeTrue();

            $parser = new class implements
                ExpressionParserInterface,
                StylesheetParserInterface {
                public function parse(
                    string $source,
                    ParseOptions $options = new ParseOptions(),
                ): ParsedStylesheet {
                    return new ParsedStylesheet(new RootNode([
                        new StringNode('not-a-rule'),
                    ]), $source);
                }

                public function parseInlineExpression(
                    string $expr,
                    ParseOptions $options = new ParseOptions(),
                ): AstNode {
                    return new StringNode($expr);
                }
            };

            $ctx       = new CompilerContext();
            $runtime   = RuntimeFactory::createRuntime(context: $ctx, parser: $parser);
            $condition = $runtime->condition();
            $env       = new Environment();

            expect($condition->evaluate('func(test)', $env))->toBeTrue()
                ->and(
                    $ctx->session()->conditionCacheState->literalValue['func(test)'],
                )->toBeInstanceOf(
                    SassString::class,
                )
                ->and(
                    $ctx->session()->conditionCacheState->literalValue['func(test)']->value,
                )->toBe(
                    'func(test)',
                );
        },
    );
});
