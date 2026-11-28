<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\InvalidCssValueException;

use function count;
use function in_array;

final class CssValueValidator
{
    /** @param list<SassValue> $arguments */
    public static function validateArguments(array $arguments): void
    {
        foreach ($arguments as $argument) {
            self::validateArgument($argument);
        }
    }

    /** @param list<SassValue> $arguments */
    public static function validateRestArguments(array $arguments): void
    {
        if ($arguments === []) {
            throw new InvalidCssValueException("() isn't a valid CSS value.");
        }

        foreach ($arguments as $argument) {
            self::validateArgument($argument, true);
        }
    }

    private static function validateArgument(
        SassValue $argument,
        bool $allowEmptyList = false,
    ): void {
        if (
            $argument instanceof SassFunctionRef
            || $argument instanceof SassMixin
            || $argument instanceof SassModule
        ) {
            throw new InvalidCssValueException(
                'Callable and module values are not valid CSS values.',
            );
        }

        if ($argument instanceof SassMap) {
            throw new InvalidCssValueException('Maps are not valid CSS values.');
        }

        if ($argument instanceof SassCssFunction || $argument instanceof SassCalculation) {
            self::validateArguments($argument->arguments);

            return;
        }

        if (! $argument instanceof SassList) {
            return;
        }

        if (! $allowEmptyList && $argument->isEmptyAndUnbracketed()) {
            throw new InvalidCssValueException("() isn't a valid CSS value.");
        }

        $strict = count($argument->items) === 3
            && in_array(
                $argument->separator,
                ['space', '/'],
                true,
            )
            && SlashList::isDivisionOperator($argument->items[1]);

        foreach ($argument->items as $item) {
            self::validateArgument($item, ! $strict);
        }
    }
}
