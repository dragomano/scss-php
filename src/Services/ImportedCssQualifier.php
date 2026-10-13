<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Selector\NestedSelectorCombiner;

use function explode;
use function implode;
use function ltrim;
use function str_contains;
use function str_ends_with;
use function str_repeat;
use function str_starts_with;
use function strlen;
use function substr;
use function substr_count;
use function trim;

final readonly class ImportedCssQualifier
{
    public function __construct(private NestedSelectorCombiner $selectors) {}

    public function qualify(string $css, string $parentSelector): string
    {
        $lines     = explode("\n", $css);
        $result    = [];
        $depth     = 0;
        $wrapDepth = 0;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($depth === 0 && $wrapDepth === 0) {
                if (
                    $trimmed !== ''
                    && str_ends_with($trimmed, '{')
                    && ! str_starts_with($trimmed, '@')
                ) {
                    $selector = trim(substr($trimmed, 0, -1));

                    if ($selector !== '') {
                        $leadingSpaces = strlen($line) - strlen(ltrim($line, ' '));
                        $indent        = str_repeat(' ', $leadingSpaces);

                        if (str_contains($selector, '&')) {
                            $result[]  = $indent . $parentSelector . ' {';
                            $result[]  = '  ' . $line;
                            $wrapDepth = 1;
                        } else {
                            $combined = $this->selectors->combine($selector, $parentSelector);
                            $result[] = $indent . $combined . ' {';
                        }
                    } else {
                        $result[] = $line;
                    }
                } else {
                    $result[] = $line;
                }
            } elseif ($wrapDepth > 0) {
                $result[] = $trimmed === '' ? $line : '  ' . $line;
            } else {
                $result[] = $line;
            }

            $depth += substr_count($line, '{') - substr_count($line, '}');

            if ($wrapDepth > 0 && $depth === 0) {
                $result[]  = '}';
                $wrapDepth = 0;
            }
        }

        return implode("\n", $result);
    }
}
