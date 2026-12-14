<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Override;

use function count;
use function in_array;
use function strtolower;

final readonly class ArithmeticListEvaluator implements ArithmeticListEvaluatorInterface
{
    public function __construct(
        private ArithmeticEvaluator $arithmetic,
        private ValueSerializerInterface $serializer,
        private Style $style,
    ) {}

    #[Override]
    public function evaluate(
        SassList $list,
        bool $strict,
        Environment $env,
        bool $insideCalc = false,
    ): ?SassValue {
        $callback = $strict ? null : function (array $items) use ($env): ?string {
            /** @var array<int, SassValue> $items */
            return $this->detectUnsupportedOperation($items, $env);
        };

        return $this->arithmetic->evaluate($list, $strict, $callback, $insideCalc);
    }

    /**
     * @param array<int, SassValue> $items
     */
    public function detectUnsupportedOperation(array $items, Environment $env): ?string
    {
        if (count($items) < 3 || count($items) % 2 === 0) {
            return null;
        }

        for ($i = 1; $i < count($items); $i += 2) {
            $operator = $items[$i];

            if (
                ! ($operator instanceof SassString)
                || ! in_array(
                    $operator->value,
                    ['+', '-', '*', '/'],
                    true,
                )
            ) {
                continue;
            }

            $left  = $items[$i - 1];
            $right = $items[$i + 1];

            if (
                ! $this->containsCalculationValue($left)
                && ! $this->containsCalculationValue($right)
            ) {
                continue;
            }

            if ($operator->value === '/') {
                continue;
            }

            return $this->serializer->serialize($left, $this->style)
                . ' '
                . $operator->value
                . ' '
                . $this->serializer->serialize($right, $this->style);
        }

        return null;
    }

    private function containsCalculationValue(SassValue $node): bool
    {
        if ($node instanceof SassCssFunction || $node instanceof SassCalculation) {
            if (in_array(
                strtolower($node->name),
                ['calc', 'min', 'max', 'clamp'],
                true,
            )) {
                return true;
            }

            foreach ($node->arguments as $argument) {
                if ($this->containsCalculationValue($argument)) {
                    return true;
                }
            }

            return false;
        }

        if ($node instanceof SassList) {
            foreach ($node->items as $item) {
                if ($this->containsCalculationValue($item)) {
                    return true;
                }
            }
        }

        return false;
    }
}
