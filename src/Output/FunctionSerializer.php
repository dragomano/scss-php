<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use function array_pop;
use function count;
use function implode;
use function in_array;
use function str_replace;
use function strtolower;

final readonly class FunctionSerializer
{
    /** @var list<string> */
    private const MODERN_COLOR_FUNCTIONS = ['hwb', 'lab', 'lch', 'oklab', 'oklch', 'color'];

    /**
     * @param list<string> $arguments
     */
    public static function serialize(string $name, array $arguments): string
    {
        $normalizedName = strtolower($name);

        if (in_array($normalizedName, self::MODERN_COLOR_FUNCTIONS, true)) {
            $channels = $normalizedName === 'color' ? 4 : 3;

            if ($arguments !== [] && count($arguments) > $channels) {
                $alpha = array_pop($arguments);
                $joined = implode(' ', $arguments) . ' / ' . $alpha;
            } else {
                $joined = implode(' ', $arguments);
            }
        } else {
            $joined = implode(', ', $arguments);

            if ($normalizedName === 'calc') {
                $joined = str_replace(' + -', ' - ', $joined);
                $joined = str_replace(' - -', ' + ', $joined);
            }
        }

        return $name . '(' . $joined . ')';
    }
}
