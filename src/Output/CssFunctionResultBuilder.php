<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Style;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\CalculationExpressionNormalizer;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CssFunctionResult;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use LogicException;

use function count;
use function max;
use function str_repeat;
use function strtolower;

final readonly class CssFunctionResultBuilder
{
    public function __construct(
        private ValueSerializerInterface $serializer = new ValueSerializer(),
        private CssColorArgumentSerializer $colorArguments = new CssColorArgumentSerializer(),
        private CalculationSerializer $calculations = new CalculationSerializer(),
    ) {}

    /** @param list<SassValue> $arguments */
    public function build(string $name, array $arguments): SassString
    {
        foreach ($arguments as $argument) {
            $this->validateArgument($argument);
        }

        return CssFunctionResult::fromArgumentTexts(
            $name,
            $this->serializeArguments($arguments),
        );
    }

    public function prepareCalculation(SassCalculation $value): SassCalculation
    {
        $this->validateArgument($value);

        return $this->prepareCalculationCall($value);
    }

    private function prepareCalculationCall(SassCalculation $value): SassCalculation
    {
        $arguments = [];

        foreach ($value->arguments as $argument) {
            $prepared = $this->prepareCalculationOperand($argument);

            $normalized = CalculationExpressionNormalizer::normalizeArgument(
                $prepared,
                $value->name,
            );

            $arguments[] = $normalized === $prepared
                ? $prepared
                : $this->prepareCalculationOperand($normalized);
        }

        if (strtolower($value->name) === 'calc' && count(
            $arguments,
        ) === 1 && $arguments[0] instanceof SassCalculation) {
            return $arguments[0];
        }

        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    private function prepareCalculationOperand(SassValue $value): SassValue
    {
        if ($value instanceof SassCalculation) {
            return $this->prepareCalculationCall($value);
        }

        if ($value instanceof SassCalculationOperation) {
            $left  = $this->prepareCalculationOperand($value->left);
            $right = $this->prepareCalculationOperand($value->right);

            $operation = $left === $value->left && $right === $value->right
                ? $value : new SassCalculationOperation($value->operator, $left, $right);

            $normalized = CalculationExpressionNormalizer::normalizeOperation($operation);

            return $normalized === $operation ? $operation : new SassCalculationOperation(
                $normalized->operator,
                $normalized->left === $left ? $left : $this->prepareCalculationOperand(
                    $normalized->left,
                ),
                $normalized->right === $right ? $right : $this->prepareCalculationOperand(
                    $normalized->right,
                ),
            );
        }

        if ($value instanceof SassCalculationGroup) {
            $operand = $this->prepareCalculationOperand($value->value);

            if ($operand instanceof SassString) {
                $count = max(1, $value->parenthesized);

                return new SassString(str_repeat('(', $count) . $operand->value . str_repeat(
                    ')',
                    $count,
                ), );
            }

            return $operand === $value->value
                ? $value
                : new SassCalculationGroup($operand, $value->parenthesized);
        }

        if ($value instanceof SassCssFunction) {
            return new SassString($this->serializeArgument($value, Style::EXPANDED, true));
        }

        if ($value instanceof SassCalculationSequence) {
            $items = [];

            foreach ($value->items as $item) {
                $items[] = $this->prepareCalculationOperand($item);
            }

            return new SassString($this->serializeCalculation(
                new SassCalculationSequence($items),
            ), );
        }

        return $value;
    }

    /**
     * @param list<SassValue> $arguments
     * @return list<string>
     */
    private function serializeArguments(array $arguments): array
    {
        $texts = [];

        $serializeValue = $this->serializeArgument(...);

        foreach ($arguments as $argument) {
            $texts[] = CssArgumentSerializer::serialize(
                $argument,
                Style::EXPANDED,
                $serializeValue,
                true,
            );
        }

        return $texts;
    }

    private function serializeArgument(
        SassValue $value,
        Style $style,
        bool $compactSlash,
    ): string {
        if ($value instanceof SassColor) {
            return $this->colorArguments->serialize($value, $this->serializer);
        }

        if ($value instanceof SassCalculation) {
            return $this->serializeCalculation($this->prepareCalculationCall($value));
        }

        if ($value instanceof SassCssFunction) {
            return CssFunctionResult::compose(
                $value->name,
                $this->serializeArguments($value->arguments),
            );
        }

        return $this->serializer->serialize($value, $style);
    }

    private function serializeCalculation(SassValue $value): string
    {
        return $this->calculations->serialize(
            $value,
            Style::EXPANDED,
            fn(SassValue $inner): string => $inner instanceof SassNumber
                ? $this->serializer->serializeCalculationOperand(
                    $inner,
                    Style::EXPANDED,
                    true,
                )
                : $this->serializeArgument(
                    $inner,
                    Style::EXPANDED,
                    false,
                ),
            true,
        );
    }

    private function validateArgument(SassValue $value, bool $allowSlash = false): void
    {
        if (
            $value instanceof SassBoolean
            || $value instanceof SassNull
            || $value instanceof SassString
            || $value instanceof SassNumber
            || (
                $allowSlash
                && $value instanceof SassSlashOperator
            )
        ) {
            return;
        }

        if ($value instanceof SassColor) {
            $this->colorArguments->validate($value);

            return;
        }

        if ($value instanceof SassCssFunction) {
            foreach ($value->arguments as $argument) {
                $this->validateArgument($argument);
            }

            return;
        }

        if ($value instanceof SassCalculation) {
            foreach ($value->arguments as $argument) {
                $this->validateCalculationArgument($argument);
            }

            return;
        }

        if ($value instanceof SassMap) {
            throw new InvalidCssValueException($value->pairs === []
                ? "() isn't a valid CSS value."
                : 'Maps are not valid CSS values.');
        }

        if ($value instanceof SassList && ! $value instanceof SassArgumentList) {
            if ($value->isEmptyAndUnbracketed()) {
                throw new InvalidCssValueException("() isn't a valid CSS value.");
            }

            foreach ($value->items as $item) {
                $this->validateArgument(
                    $item,
                    $value->separator === 'space' && count($value->items) > 1,
                );
            }

            return;
        }

        if (
            $value instanceof SassFunctionRef
            || $value instanceof SassMixin
            || $value instanceof SassModule
        ) {
            throw new InvalidCssValueException(
                'Callable and module values are not valid CSS values.',
            );
        }

        throw new LogicException('Canonical CSS argument is not prepared: ' . $value::class);
    }

    private function validateCalculationArgument(
        SassValue $value,
        bool $allowCompound = false,
    ): void {
        if ($value instanceof SassNumber) {
            if (! $allowCompound && ! UnitConverter::isSimpleUnit($value->unit)) {
                throw new InvalidCssValueException(
                    'Compound units are not supported by this calculation operand.',
                );
            }

            return;
        }

        if ($value instanceof SassString && ! $value->quoted) {
            return;
        }

        if ($value instanceof SassCalculationGroup) {
            $this->validateCalculationArgument($value->value, $allowCompound);

            return;
        }

        if ($value instanceof SassCalculationSequence) {
            if ($value->separator !== 'space' || $value->bracketed || $value->items === []) {
                throw new InvalidCssValueException('Unsupported calculation sequence.');
            }

            $previousOpaque = true;

            foreach ($value->items as $item) {
                $this->validateCalculationArgument($item, true);

                while ($item instanceof SassCalculationGroup) {
                    $item = $item->value;
                }

                $opaque = $item instanceof SassString
                    || $item instanceof SassCssFunction
                    || $item instanceof SassCalculationSequence;

                if (! $previousOpaque && ! $opaque) {
                    throw new InvalidCssValueException('Missing math operator.');
                }

                $previousOpaque = $opaque;
            }

            return;
        }

        if ($value instanceof SassCalculationOperation) {
            $allowsCompound = $value->operator === CalculationOperator::Multiply
                || $value->operator === CalculationOperator::Divide;

            $this->validateCalculationArgument($value->left, $allowsCompound);
            $this->validateCalculationArgument($value->right, $allowsCompound);

            return;
        }

        if ($value instanceof SassCalculation || $value instanceof SassCssFunction) {
            $this->validateArgument($value);

            return;
        }

        if (
            $value instanceof SassString
            || $value instanceof SassBoolean
            || $value instanceof SassNull
            || $value instanceof SassColor
            || $value instanceof SassList
            || $value instanceof SassMap
            || $value instanceof SassFunctionRef
            || $value instanceof SassMixin
            || $value instanceof SassModule
        ) {
            throw new InvalidCssValueException(
                'Unsupported calculation operand: ' . $value::class,
            );
        }

        throw new LogicException('Canonical CSS argument is not prepared: ' . $value::class);
    }
}
