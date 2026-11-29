<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final readonly class SassArgumentList extends SassList
{
    /**
     * @param list<SassValue> $items
     * @param array<array-key, SassValue> $keywords
     */
    public function __construct(
        array $items = [],
        string $separator = 'comma',
        bool $bracketed = false,
        public array $keywords = [],
    ) {
        parent::__construct($items, $separator, $bracketed);
    }

    public function keywordMap(): SassMap
    {
        $pairs = [];

        foreach ($this->keywords as $name => $value) {
            $pairs[] = ['key' => new SassString((string) $name), 'value' => $value];
        }

        return new SassMap($pairs);
    }
}
