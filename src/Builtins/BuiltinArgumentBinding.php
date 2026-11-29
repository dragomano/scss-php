<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Values\SassValue;

final readonly class BuiltinArgumentBinding
{
    /**
     * @param array<int, SassValue> $positional
     * @param list<string> $unknownNames
     */
    public function __construct(
        public array $positional,
        private array $unknownNames,
    ) {}

    /** @return array<int, SassValue> */
    public function validatedPositional(): array
    {
        if ($this->unknownNames !== []) {
            throw new UnknownParameterException(...$this->unknownNames);
        }

        return $this->positional;
    }
}
