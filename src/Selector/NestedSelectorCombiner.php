<?php

declare(strict_types=1);

namespace Bugo\SCSS\Selector;

use function ltrim;
use function str_starts_with;

final readonly class NestedSelectorCombiner
{
    public function __construct(private SelectorTokenizer $tokenizer) {}

    public function combine(string $selector, string $parentSelector): string
    {
        $selectorParts = $this->tokenizer->splitAtTopLevel(
            $selector,
            [','],
            handleQuotes: true,
            trim: false,
        );
        $parentParts   = $this->tokenizer->splitAtTopLevel(
            $parentSelector,
            [','],
            handleQuotes: true,
            trim: false,
        );

        if ($selectorParts === [] || $parentParts === []) {
            return $selector;
        }

        $combined = [];
        $breaks   = [];

        foreach ($parentParts as $pi => $parentPart) {
            $parentHasBreak = str_starts_with($parentPart, "\n");
            $trimmedParent  = ltrim($parentPart);

            foreach ($selectorParts as $cj => $selectorPart) {
                $childHasBreak   = str_starts_with($selectorPart, "\n");
                $trimmedSelector = ltrim($selectorPart);

                $needsBreak = ($parentHasBreak && $pi > 0) || ($childHasBreak && $cj > 0);

                $combined[] = $trimmedParent . ' ' . $trimmedSelector;
                $breaks[]   = $needsBreak;
            }
        }

        $result = '';

        foreach ($combined as $i => $part) {
            if ($i > 0) {
                $result .= $breaks[$i] ? ",\n" : ', ';
            }

            $result .= $part;
        }

        return $result;
    }
}
