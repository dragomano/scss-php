<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use LogicException;

final readonly class StringConcatenation
{
    public function __construct(
        private ValueSerializerInterface $serializer = new ValueSerializer(),
    ) {}

    public function apply(SassValue $left, string $operator, SassValue $right): SassString
    {
        [$value, $quoted] = self::combine(
            $this->operandText($left, $operator),
            $operator,
            $this->operandText($right, $operator),
            $left instanceof SassString ? $left->quoted : null,
            $right instanceof SassString ? $right->quoted : null,
        );

        return new SassString($value, $quoted);
    }

    /** @return array{string, bool} */
    public static function combine(
        string $left,
        string $operator,
        string $right,
        ?bool $leftQuoted,
        ?bool $rightQuoted,
    ): array {
        if ($operator !== '+' && $operator !== '-') {
            throw new LogicException('Unsupported string operator: ' . $operator);
        }

        return [
            $left . ($operator === '+' ? '' : $operator) . $right,
            $operator === '+' && ($leftQuoted ?? $rightQuoted ?? false),
        ];
    }

    private function operandText(SassValue $value, string $operator): string
    {
        if ($value instanceof SassNull) {
            return '';
        }

        if ($value instanceof SassString && ($operator === '+' || ! $value->quoted)) {
            return $value->value;
        }

        return $this->serializer->serialize($value);
    }
}
