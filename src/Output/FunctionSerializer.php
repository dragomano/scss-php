<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Values\CssFunctionResult;

use function array_pop;
use function count;
use function implode;
use function in_array;
use function str_replace;
use function strtolower;

final readonly class FunctionSerializer
{
    /**
     * @param list<string> $arguments
     */
    public static function serialize(string $name, array $arguments): string
    {
        $normalizedName = strtolower($name);

        $space = ColorChannelSchema::spaceForFunction($normalizedName, caseSensitive: true);

        if (! in_array(
            $space,
            [null, 'rgb', 'hsl'],
            true,
        )) {
            $channels = $space === 'color' ? 4 : 3;

            $alpha = $arguments !== [] && count($arguments) > $channels
                ? array_pop($arguments)
                : null;

            return self::serializeModernColor($name, $arguments, $alpha);
        } elseif ($normalizedName === 'calc') {
            $joined = implode(', ', $arguments);
            $joined = str_replace(' + -', ' - ', $joined);
            $joined = str_replace(' - -', ' + ', $joined);
        } else {
            return CssFunctionResult::compose($name, $arguments);
        }

        return $name . '(' . $joined . ')';
    }

    /** @param list<string> $channels */
    public static function serializeModernColor(
        string $name,
        array $channels,
        ?string $alpha = null,
    ): string {
        $joined = implode(' ', $channels);

        if ($alpha !== null) {
            $joined .= ' / ' . $alpha;
        }

        return $name . '(' . $joined . ')';
    }
}
