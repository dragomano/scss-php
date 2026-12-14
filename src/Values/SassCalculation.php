<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use InvalidArgumentException;

use function array_flip;
use function strtolower;

final readonly class SassCalculation implements SassValue
{
    /** @var array<int, string> */
    public const array SUPPORTED_FUNCTIONS = [
        'abs',
        'acos',
        'asin',
        'atan',
        'atan2',
        'clamp',
        'cos',
        'exp',
        'hypot',
        'log',
        'max',
        'min',
        'mod',
        'pow',
        'rem',
        'round',
        'sign',
        'sin',
        'sqrt',
        'tan',
        'calc',
        'calc-size',
    ];

    /**
     * @param list<SassValue> $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
    ) {
        if (! self::isCalculationFunctionName($name)) {
            throw new InvalidArgumentException('Unknown calculation function: ' . $name);
        }
    }

    public static function isCalculationFunctionName(string $name): bool
    {
        /** @var array<string, int>|null $set */
        static $set = null;

        $set ??= array_flip(self::SUPPORTED_FUNCTIONS);

        return isset($set[strtolower($name)]);
    }
}
