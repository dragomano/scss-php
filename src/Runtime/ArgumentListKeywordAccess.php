<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use WeakMap;

use function array_keys;
use function array_map;
use function strval;

final class ArgumentListKeywordAccess
{
    /** @var WeakMap<SassArgumentList, true> */
    private WeakMap $accessed;

    public function __construct()
    {
        /** @var WeakMap<SassArgumentList, true> $accessed */
        $accessed = new WeakMap();

        $this->accessed = $accessed;
    }

    public function keywords(SassValue $value, string $context = 'meta.keywords()'): SassMap
    {
        if (! $value instanceof SassArgumentList) {
            throw new InvalidArgumentTypeException(
                $context,
                'arglist',
                SassValueType::fromValue($value)->value,
            );
        }

        $this->markAccessed($value);

        return $value->keywordMap();
    }

    public function markAccessed(SassArgumentList $arguments): void
    {
        $this->accessed[$arguments] = true;
    }

    public function forwardSpreadValue(SassValue $value): ResolvedCallArguments
    {
        $resolved = ResolvedCallArguments::fromSpreadValue($value);
        if ($value instanceof SassArgumentList) {
            $this->markAccessed($value);
        }

        return $resolved;
    }

    public function requireUsed(?SassArgumentList $arguments): void
    {
        if ($arguments === null) {
            return;
        }

        $names = $this->unusedKeywordNames($arguments);

        if ($names !== []) {
            throw new UnknownParameterException(...$names);
        }
    }

    public function wereAccessed(SassArgumentList $arguments): bool
    {
        return isset($this->accessed[$arguments]);
    }

    /** @return list<string> */
    public function unusedKeywordNames(SassArgumentList $arguments): array
    {
        return $this->wereAccessed($arguments)
            ? []
            : array_map(strval(...), array_keys($arguments->keywords));
    }
}
