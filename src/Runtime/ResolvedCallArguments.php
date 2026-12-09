<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Closure;

final readonly class ResolvedCallArguments
{
    /**
     * @param list<SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    public function __construct(
        public array $positional,
        public array $named,
        public string $separator = 'comma',
    ) {}

    /** @param (Closure(SassString): void)|null $onKeyword */
    public static function fromSpreadValue(SassValue $value, ?Closure $onKeyword = null): self
    {
        if ($value instanceof SassMap) {
            $named = [];

            foreach ($value->pairs as $pair) {
                $key = $pair['key'];

                if (! $key instanceof SassString) {
                    throw new SassErrorException(
                        'Keyword argument names from spread maps must be strings.',
                    );
                }

                $onKeyword?->__invoke($key);

                $named[$key->value] = $pair['value'];
            }

            return new self([], $named);
        }

        if ($value instanceof SassList) {
            return new self(
                $value->items,
                $value instanceof SassArgumentList ? $value->keywords : [],
                $value->separator,
            );
        }

        return new self([$value], []);
    }
}
