<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Services\CalculationArgumentNormalizer;

describe('CalculationArgumentNormalizer', function () {
    it('unwraps named calc arguments during normalization', function () {
        $normalizer = new CalculationArgumentNormalizer();

        $result = $normalizer->normalize('calc', [
            new NamedArgumentNode('size', new FunctionNode('calc', [new NumberNode(10, 'px')])),
        ]);

        expect($result)->toHaveCount(1)
            ->and($result[0])->toBeInstanceOf(NamedArgumentNode::class);

        /** @var NamedArgumentNode $namedArgument */
        $namedArgument = $result[0];

        expect($namedArgument->name)->toBe('size')
            ->and($namedArgument->value)->toBeInstanceOf(NumberNode::class);

        /** @var NumberNode $value */
        $value = $namedArgument->value;

        expect($value->value)->toBe(10)
            ->and($value->unit)->toBe('px');
    });

    it('preserves named arguments and argument list keywords', function () {
        $normalizer = new CalculationArgumentNormalizer();

        $arguments = [
            new NamedArgumentNode('width', new NumberNode(10, 'px')),
            new ArgumentListNode(
                [new NumberNode(20, 'px')],
                'comma',
                false,
                ['height' => new NumberNode(30, 'px')],
            ),
        ];

        /** @var array{NamedArgumentNode, ArgumentListNode} $normalized */
        $normalized = $normalizer->normalize('calc', $arguments);

        expect($normalized)->toHaveCount(2)
            ->and($normalized[0])->toBeInstanceOf(NamedArgumentNode::class)
            ->and($normalized[0]->name)->toBe('width')
            ->and($normalized[0]->value)->toBeInstanceOf(NumberNode::class)
            ->and($normalized[0]->value->value)->toBe(10)
            ->and($normalized[1])->toBeInstanceOf(ArgumentListNode::class)
            ->and($normalized[1]->items)->toHaveCount(1)
            ->and($normalized[1]->items[0])->toBeInstanceOf(NumberNode::class)
            ->and($normalized[1]->items[0]->value)->toBe(20)
            ->and($normalized[1]->keywords)->toHaveCount(1)
            ->and($normalized[1]->keywords['height'])->toBeInstanceOf(NumberNode::class)
            ->and($normalized[1]->keywords['height']->value)->toBe(30);
    });
});
