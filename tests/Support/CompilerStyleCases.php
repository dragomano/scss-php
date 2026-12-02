<?php

declare(strict_types=1);

namespace Tests\Support;

use Bugo\SCSS\Style;

final class CompilerStyleCases
{
    /**
     * The last two values are the expected results in expanded and compressed style.
     * A null compressed result runs the case only in expanded style.
     *
     * @param array<string, list<mixed>> $cases
     * @return array<string, list<mixed>>
     */
    public static function expand(array $cases): array
    {
        $styledCases = [];

        foreach ($cases as $name => $arguments) {
            $compressed = array_pop($arguments);
            $expanded   = array_pop($arguments);

            $styledCases[$name . ' / expanded'] = [...$arguments, $expanded, Style::EXPANDED];

            if ($compressed !== null) {
                $styledCases[$name . ' / compressed'] = [
                    ...$arguments,
                    $compressed,
                    Style::COMPRESSED,
                ];
            }
        }

        return $styledCases;
    }
}
