<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;

use function strtolower;

final readonly class CalculationIntrospection
{
    public function __construct(private ValueSerializerInterface $serializer = new ValueSerializer(
        numberSerializer: new NumberSerializer(
            inspect: true,
        ),
    ), ) {}

    public function name(SassCalculation $calculation): SassString
    {
        return new SassString(strtolower($calculation->name), true);
    }

    public function arguments(SassCalculation $calculation): SassList
    {
        CalculationValueValidator::validate($calculation);

        $arguments = [];

        foreach ($calculation->arguments as $argument) {
            $argument = CalculationExpressionNormalizer::ungroup($argument);

            $arguments[] = ($argument instanceof SassCalculationOperation
                || $argument instanceof SassCalculationSequence
                || $argument instanceof SassCssFunction)
                ? new SassString($this->serializer->serialize($argument, Style::EXPANDED))
                : $argument;
        }

        return new SassList($arguments, 'comma');
    }
}
