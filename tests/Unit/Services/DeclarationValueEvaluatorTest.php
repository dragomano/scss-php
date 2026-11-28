<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\DeclarationValueEvaluator;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('DeclarationValueEvaluator', function () {
    it('rebuilds compact slash declaration values when an item changes', function () {
        $runtime = RuntimeFactory::createRuntime();

        $env = new Environment();
        $env->getCurrentScope()->setVariable('ratio', new SassNumber(16, 'px'));

        $value = new ListNode([
            new VariableReferenceNode('ratio'),
            new StringNode('/'),
            new NumberNode(9, 'px'),
        ], 'space');

        $result = RuntimeFactory::createDeclarationValues($runtime)->evaluateDeclarationValue(
            $value,
            'font',
            $env,
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result)->not->toBe($value);

        if (! $result instanceof SassList) {
            throw new RuntimeException('Expected result to be SassList.');
        }

        expect($result->items[0])->toBeInstanceOf(SassNumber::class)
            ->and($result->items[1])->toBeInstanceOf(SassString::class);

        /** @var SassNumber $firstItem */
        $firstItem = $result->items[0];
        /** @var SassString $secondItem */
        $secondItem = $result->items[1];

        expect($firstItem->value)->toBe(16)
            ->and($secondItem->value)->toBe('/');
    });

    it(
        'evaluates slash triples as division for non-compact declaration properties',
        function () {
            $runtime    = RuntimeFactory::createRuntime();
            $env        = new Environment();
            $slashValue = new ListNode(
                [new NumberNode(6, 'px'), new StringNode('/'), new NumberNode(2, 'px')],
                '/',
            );

            $result = RuntimeFactory::createDeclarationValues(
                $runtime,
            )->evaluateDeclarationValue(
                $slashValue,
                'padding',
                $env,
            );

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(3.0);
        },
    );

    it('leaves multi slash chains with non numeric operands un-divided', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();

        $env->getCurrentScope()->setVariable('x', new SassString('red'));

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

        $result = RuntimeFactory::createDeclarationValues($runtime)->evaluateDeclarationValue(
            $chain,
            'flex',
            $env,
        );

        expect($result)->toBeInstanceOf(SassList::class)
            ->and($result->items[0])->toBeInstanceOf(SassString::class)
            ->and($result->items[0]->value)->toContain('red');
    });
});

describe('DeclarationValueEvaluator with explicit ports', function () {
    beforeEach(function () {
        $this->env           = new Environment();
        $this->evaluation    = mock(AstValueEvaluatorInterface::class);
        $this->slashDivision = mock(AstValueEvaluatorInterface::class);
        $this->declarations  = new DeclarationValueEvaluator(
            Style::EXPANDED,
            $this->evaluation,
            $this->slashDivision,
        );
    });

    it(
        'preserves compact-property slash values through the ordinary evaluator',
        function (string $property) {
            $source   = new ListNode([
                new NumberNode(16),
                new StringNode('/'),
                new NumberNode(9),
            ], 'space');
            $resolved = new SassList([
                new SassNumber(16),
                new SassString('/'),
                new SassNumber(9),
            ]);

            $this->evaluation->shouldReceive('evaluate')->once()->with(
                $source,
                $this->env,
            )->andReturn($resolved);
            $this->slashDivision->shouldNotReceive('evaluate');

            expect($this->declarations->evaluateDeclarationValue(
                $source,
                $property,
                $this->env,
            ), )->toBe($resolved)
                ->and(
                    $this->declarations->normalizeDeclarationSlashSpacing($property, '16 / 9'),
                )->toBe(
                    '16/9',
                );
        },
    )->with(['font', 'FONT', 'aspect-ratio']);

    it(
        'routes computed triples to division and leaves literal triples with ordinary evaluation',
        function () {
            $computed = new ListNode([
                new NumberNode(
                    6,
                    'px',
                    false,
                ),
                new StringNode('/'),
                new NumberNode(2),
            ], 'space');
            $literal  = new ListNode([
                new NumberNode(6, 'px'),
                new StringNode('/'),
                new NumberNode(2),
            ], 'space');
            $result   = new SassNumber(
                3,
                'px',
                false,
            );
            $ready = new SassList([
                new SassNumber(6, 'px'),
                new SassString('/'),
                new SassNumber(2),
            ]);

            $this->slashDivision->shouldReceive('evaluate')->once()->with(
                $computed,
                $this->env,
            )->andReturn($result);
            $this->evaluation->shouldReceive('evaluate')->once()->with(
                $literal,
                $this->env,
            )->andReturn($ready);

            expect($this->declarations->evaluateDeclarationValue(
                $computed,
                'width',
                $this->env,
            ), )->toBe($result)
                ->and($this->declarations->evaluateDeclarationValue(
                    $literal,
                    'width',
                    $this->env,
                ), )->toBe($ready)
                ->and(
                    $this->declarations->normalizeDeclarationSlashSpacing('width', '6px / 2'),
                )->toBe(
                    '6px / 2',
                );
        },
    );

    it(
        'evaluates parenthesized slash chains left to right in the original environment',
        function () {
            $first  = new NumberNode(64, 'px');
            $second = new NumberNode(2);
            $third  = new NumberNode(4);
            $chain  = new ListNode(
                [
                    $first,
                    new StringNode('/'),
                    $second,
                    new StringNode('/'),
                    $third,
                ],
                'space',
                parenthesized: 1,
            );

            foreach ([$first, $second, $third] as $operand) {
                $this->evaluation->shouldReceive('evaluate')->once()->with(
                    $operand,
                    $this->env,
                )->andReturn(new SassNumber($operand->value, $operand->unit));
            }

            $this->slashDivision->shouldNotReceive('evaluate');

            $result = $this->declarations->evaluateDeclarationValue(
                $chain,
                'width',
                $this->env,
            );

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBe(8.0)
                ->and($result->unit)->toBe('px');
        },
    );

    it(
        'uses the explicit output style and excludes custom properties from named-color compression',
        function () {
            $compressed = new DeclarationValueEvaluator(
                Style::COMPRESSED,
                $this->evaluation,
                $this->slashDivision,
            );

            expect(
                $this->declarations->shouldCompressNamedColorForProperty('color'),
            )->toBeFalse()
                ->and($compressed->shouldCompressNamedColorForProperty('color'))->toBeTrue()
                ->and($compressed->shouldCompressNamedColorForProperty('--color'))->toBeFalse();
        },
    );
});
