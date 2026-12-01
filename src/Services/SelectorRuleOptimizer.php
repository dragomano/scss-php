<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use function count;
use function ctype_alpha;
use function explode;
use function implode;
use function ltrim;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr_count;
use function trim;

final class SelectorRuleOptimizer
{
    public function optimizeRuleBlock(string $ruleBlock): string
    {
        if (substr_count($ruleBlock, ';') < 2 && ! str_contains($ruleBlock, "\n\n")) {
            return $ruleBlock;
        }

        $lines = explode("\n", $ruleBlock);

        if (count($lines) < 3) {
            return $ruleBlock;
        }

        $properties   = [];
        $resultLines  = [];
        $needsCleanup = false;
        $depth        = 0;

        foreach ($lines as $line) {
            $trimmedLine = trim($line);

            if ($depth === 1) {
                $property     = $this->extractDeclarationProperty($trimmedLine);
                $needsCleanup = $needsCleanup || $trimmedLine === ''
                    || ($property !== null && isset($properties[$property]));

                if ($property !== null) {
                    $properties[$property] = true;
                }
            }

            if ($depth < 1 || $trimmedLine !== '') {
                $resultLines[] = $line;
            }

            $depth += substr_count($line, '{') - substr_count($line, '}');
        }

        return $needsCleanup && $properties !== [] ? implode("\n", $resultLines) : $ruleBlock;
    }

    public function optimizeAdjacentSiblingRuleBlocks(string $block): string
    {
        $lines = explode("\n", $block);
        $count = count($lines);

        if ($count < 5) {
            return $block;
        }

        $result = [];
        $index  = 0;

        while ($index < $count) {
            $line = $lines[$index];

            if (! $this->isSimpleSiblingRuleStart($lines, $index)) {
                $result[] = $line;
                $index++;

                continue;
            }

            $selector = trim($line);
            $body     = [];

            $index++;

            while ($index < $count && trim($lines[$index]) !== '}') {
                $body[] = $lines[$index];

                $index++;
            }

            if ($index >= $count) {
                $result[] = $line;

                foreach ($body as $bodyLine) {
                    $result[] = $bodyLine;
                }

                break;
            }

            while (true) {
                $nextIndex = $index + 1;

                while ($nextIndex < $count && trim($lines[$nextIndex]) === '') {
                    $nextIndex++;
                }

                if (! $this->isMatchingSimpleSiblingRuleStart($lines, $nextIndex, $selector)) {
                    break;
                }

                $index = $nextIndex + 1;

                while ($index < $count && trim($lines[$index]) !== '}') {
                    $body[] = $lines[$index];

                    $index++;
                }

                if ($index >= $count) {
                    break;
                }
            }

            $result[] = $line;
            foreach ($body as $bodyLine) {
                $result[] = $bodyLine;
            }

            if ($index >= $count) {
                break;
            }

            $result[] = $lines[$index];

            $index++;
        }

        return implode("\n", $result);
    }

    private function extractDeclarationProperty(string $line): ?string
    {
        if ($line === '' || ! str_ends_with($line, ';')) {
            return null;
        }

        $trimmed = ltrim($line);

        $length = strlen($trimmed);
        $index  = 0;
        $first  = $trimmed[$index];

        if (! (ctype_alpha($first) || $first === '-')) {
            return null;
        }

        $property = $first;

        $index++;

        while ($index < $length) {
            $char = $trimmed[$index];

            if (! ctype_alpha($char) && $char !== '-' && ($char < '0' || $char > '9')) {
                break;
            }

            $property .= $char;

            $index++;
        }

        while ($index < $length && $trimmed[$index] === ' ') {
            $index++;
        }

        if ($index >= $length || $trimmed[$index] !== ':') {
            return null;
        }

        return strtolower($property);
    }

    /**
     * @param array<int, string> $lines
     */
    private function isSimpleSiblingRuleStart(array $lines, int $index): bool
    {
        $line = trim($lines[$index] ?? '');

        if ($line === '' || str_starts_with($line, '@') || ! str_ends_with($line, '{')) {
            return false;
        }

        $nextLine = $lines[$index + 1] ?? null;

        if ($nextLine === null || trim($nextLine) === '' || trim($nextLine) === '}') {
            return false;
        }

        return ! str_ends_with(trim($nextLine), '{');
    }

    /**
     * @param array<int, string> $lines
     */
    private function isMatchingSimpleSiblingRuleStart(
        array $lines,
        int $index,
        string $selector,
    ): bool {
        if (! isset($lines[$index]) || trim($lines[$index]) !== $selector) {
            return false;
        }

        return $this->isSimpleSiblingRuleStart($lines, $index);
    }
}
