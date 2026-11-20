<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;

use function count;

final readonly class EachLoopBinder implements EachLoopBinderInterface
{
    public function __construct(
        private SlashDivisionEvaluator $slashDivision,
    ) {}

    public function items(SassValue $iterableValue): array
    {
        if ($iterableValue instanceof SassList) {
            return $iterableValue->items;
        }

        if ($iterableValue instanceof SassMap) {
            $items = [];

            foreach ($iterableValue->pairs as $pair) {
                $items[] = new SassList([$pair['key'], $pair['value']]);
            }

            return $items;
        }

        return [$iterableValue];
    }

    public function assign(array $variables, SassValue $item, Environment $env): void
    {
        $item = $this->slashDivision->applySlashArithmetic($item);

        if (count($variables) === 1) {
            $env->getCurrentScope()->setVariable($variables[0], $item);

            return;
        }

        $values = [$item];

        if ($item instanceof SassList) {
            $values = $item->items;
        }

        foreach ($variables as $index => $name) {
            $env->getCurrentScope()->setVariable(
                $name,
                $values[$index] ?? SassNull::instance(),
            );
        }
    }
}
