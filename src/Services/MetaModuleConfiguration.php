<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValueType;
use Closure;

final readonly class MetaModuleConfiguration
{
    /** @param Closure(): SourceMapState $sourceMaps */
    public function __construct(private Closure $sourceMaps) {}

    /** @return array<string, VariableEntry> */
    public function fromArguments(
        ResolvedCallArguments $arguments,
        ?string $strictCall = null,
    ): array {
        $value = $arguments->named['with']
            ?? ($strictCall === null ? null : ($arguments->positional[1] ?? null));

        if (! $value instanceof SassMap) {
            if (
                $strictCall !== null
                && $value !== null
                && ! $value instanceof SassNull
                && ! (
                    $value instanceof SassList
                    && $value->isEmptyAndUnbracketed()
                )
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

        $maps = ($this->sourceMaps)();

        foreach ($value->pairs as $index => $pair) {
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

            $configuration[$pair['key']->value] = new VariableEntry(
                $pair['value'],
                valuePosition: $maps->mapValuePosition($value, $index),
            );
        }

        return $configuration;
    }
}
