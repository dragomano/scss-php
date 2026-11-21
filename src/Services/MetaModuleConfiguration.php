<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;

final class MetaModuleConfiguration
{
    /** @return array<string, SassValue> */
    public static function fromArguments(ResolvedCallArguments $arguments, ?string $strictCall = null): array
    {
        $value = $arguments->named['with'] ?? ($strictCall === null ? null : ($arguments->positional[1] ?? null));

        if (! $value instanceof SassMap) {
            if ($strictCall !== null && $value !== null && ! $value instanceof SassNull
                && ! ($value instanceof SassList && ! $value->bracketed && $value->items === [])
            ) {
                throw new InvalidArgumentTypeException(
                    $strictCall . ' $with',
                    'a map',
                    SassValueType::fromValue($value)->value,
                );
            }

            return [];
        }

        $configuration = [];

        foreach ($value->pairs as $pair) {
            if (! ($pair['key'] instanceof SassString)) {
                if ($strictCall !== null) {
                    throw new InvalidArgumentTypeException(
                        $strictCall . ' $with key',
                        'a string',
                        SassValueType::fromValue($pair['key'])->value,
                    );
                }

                continue;
            }

            $configuration[$pair['key']->value] = $pair['value'];
        }

        return $configuration;
    }
}
