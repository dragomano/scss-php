<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

final class MetaModuleConfiguration
{
    /** @return array<string, SassValue> */
    public static function fromWithArgument(?SassValue $value): array
    {
        if (! $value instanceof SassMap) {
            return [];
        }

        $configuration = [];

        foreach ($value->pairs as $pair) {
            if (! ($pair['key'] instanceof SassString)) {
                continue;
            }

            $configuration[$pair['key']->value] = $pair['value'];
        }

        return $configuration;
    }
}
