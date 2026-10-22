<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;

use function array_values;
use function count;

final class CssValueValidator
{
    /** @param array<int, AstNode> $arguments */
    public static function validateArguments(array $arguments): void
    {
        foreach ($arguments as $argument) {
            self::validateArgument($argument);
        }
    }

    private static function validateArgument(
        AstNode $argument,
        bool $allowEmptyList = false,
    ): void {
        if (
            $argument instanceof FunctionReference
            || $argument instanceof MixinReference
            || $argument instanceof ModuleReference
            || $argument instanceof FunctionInvocation
        ) {
            throw new InvalidCssValueException(
                'Callable and module values are not valid CSS values.',
            );
        }

        if ($argument instanceof MapNode) {
            if ($allowEmptyList && $argument->isEmptyList) {
                return;
            }

            throw new InvalidCssValueException($argument->isEmptyList
                ? "() isn't a valid CSS value."
                : 'Maps are not valid CSS values.');
        }

        if ($argument instanceof NamedArgumentNode) {
            self::validateArgument($argument->value, $allowEmptyList);

            return;
        }

        if ($argument instanceof FunctionNode) {
            self::validateArguments($argument->arguments);

            return;
        }

        if (! $argument instanceof ListNode && ! $argument instanceof ArgumentListNode) {
            return;
        }

        if (! $allowEmptyList && ! $argument->bracketed && $argument->items === []) {
            throw new InvalidCssValueException("() isn't a valid CSS value.");
        }

        if (SlashList::divisionLeftOperand($argument) !== null) {
            $items = array_values($argument->items);

            for ($index = 0; $index < count($items); $index += 2) {
                self::validateArgument($items[$index]);
            }

            return;
        }

        foreach ($argument->items as $item) {
            self::validateArgument($item, true);
        }
    }
}
