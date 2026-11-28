<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Utils\MediaQuery;

use function array_unique;
use function array_values;
use function implode;
use function strtolower;
use function trim;

final readonly class MediaQueryMerger
{
    public function __construct(private SelectorTokenizer $tokenizer) {}

    public function combine(string $outer, string $inner): string
    {
        $outerParts = $this->tokenizer->splitAtTopLevel(
            $outer,
            [','],
            handleQuotes: true,
            trim: true,
        );
        $innerParts = $this->tokenizer->splitAtTopLevel(
            $inner,
            [','],
            handleQuotes: true,
            trim: true,
        );

        if ($outerParts === []) {
            return $inner;
        }

        if ($innerParts === []) {
            return $outer;
        }

        $combined = [];

        foreach ($outerParts as $outerPart) {
            foreach ($innerParts as $innerPart) {
                $combined[] = $this->mergeParts(trim($outerPart), trim($innerPart));
            }
        }

        return implode(', ', array_values(array_unique($combined)));
    }

    /**
     * @return string|null merged prelude; empty string when the intersection is empty
     * (the rule is removed); null when the intersection can't be represented
     * (the rule stays nested)
     */
    public function merge(string $outer, string $inner): ?string
    {
        $outerQueries = MediaQuery::parseList($outer);
        $innerQueries = MediaQuery::parseList($inner);

        if ($outerQueries === null || $innerQueries === null) {
            return $this->combine($outer, $inner);
        }

        $merged = MediaQuery::mergeLists($outerQueries, $innerQueries);

        if ($merged === null) {
            return null;
        }

        if ($merged === []) {
            return '';
        }

        return MediaQuery::serializeList($merged);
    }

    private function mergeParts(string $outerPart, string $innerPart): string
    {
        if ($outerPart === '' || strtolower($outerPart) === 'all') {
            return $innerPart;
        }

        if ($innerPart === '' || strtolower($innerPart) === 'all') {
            return $outerPart;
        }

        return $outerPart . ' and ' . $innerPart;
    }
}
