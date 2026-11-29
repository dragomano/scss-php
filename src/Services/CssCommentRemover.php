<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Parser\Support\StringHelper;

use function count;
use function implode;
use function ltrim;
use function rtrim;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;
use function trim;

final class CssCommentRemover
{
    public static function stripAll(string $text): string
    {
        $result = '';
        $length = strlen($text);
        $i      = 0;

        while ($i < $length) {
            if ($text[$i] === '/' && ($text[$i + 1] ?? '') === '*') {
                $end = strpos($text, '*/', $i + 2);

                if ($end === false) {
                    break;
                }

                $i = $end + 2;

                continue;
            }

            $result .= $text[$i];

            $i++;
        }

        return trim($result);
    }

    public static function stripLeading(string $text): string
    {
        $text = ltrim($text);

        while (str_starts_with($text, '/*')) {
            $end = strpos($text, '*/', 2);

            if ($end === false) {
                $text = '';

                break;
            }

            $text = ltrim(substr($text, $end + 2));
        }

        return $text;
    }

    public static function stripExceptTrailing(string $text): string
    {
        $trimmed = rtrim($text);

        if (str_ends_with($trimmed, '*/')) {
            $open = self::findLoudCommentOpen($trimmed, strlen($trimmed));

            if ($open !== false) {
                $head   = substr($trimmed, 0, $open);
                $tail   = substr($trimmed, $open);
                $result = '';
                $length = strlen($head);
                $i      = 0;

                while ($i < $length) {
                    if ($head[$i] === '/' && ($head[$i + 1] ?? '') === '*') {
                        $i = (int) strpos($head, '*/', $i + 2) + 2;

                        continue;
                    }

                    $result .= $head[$i];

                    $i++;
                }

                if (trim($result) !== '') {
                    return $result . $tail;
                }
            }
        }

        return self::stripAll($text);
    }

    public static function stripPrelude(string $text): string
    {
        $text   = StringHelper::trimPreservingEscapeTerminator($text);
        $length = strlen($text);

        if ($length === 0) {
            return '';
        }

        /** @var list<array{text: string, comment: bool, significant: bool}> $chunks */
        $chunks = [];
        $i      = 0;

        while ($i < $length) {
            $isLoud = $text[$i] === '/' && ($text[$i + 1] ?? '') === '*';

            if (! $isLoud) {
                $start = $i;

                while (
                    $i < $length
                    && ! (
                        $text[$i] === '/'
                        && ($text[$i + 1] ?? '') === '*'
                    )
                ) {
                    $i++;
                }

                $chunks[] = [
                    'text'        => substr($text, $start, $i - $start),
                    'comment'     => false,
                    'significant' => trim(substr($text, $start, $i - $start)) !== '',
                ];

                continue;
            }

            $end = strpos($text, '*/', $i + 2);

            if ($end === false) {
                $chunks[] = [
                    'text'        => substr($text, $i),
                    'comment'     => true,
                    'significant' => false,
                ];

                break;
            }

            $chunks[] = [
                'text'        => substr($text, $i, $end + 2 - $i),
                'comment'     => true,
                'significant' => false,
            ];

            $i = $end + 2;
        }

        $count            = count($chunks);
        $afterSignificant = false;
        $hasValueAfter    = [];

        for ($index = $count - 1; $index >= 0; $index--) {
            $hasValueAfter[$index] = $afterSignificant;

            if (! $chunks[$index]['comment'] && $chunks[$index]['significant']) {
                $afterSignificant = true;
            }
        }

        /** @var list<string> $kept */
        $kept      = [];
        $valueSeen = false;

        foreach ($chunks as $index => $chunk) {
            if (! $chunk['comment']) {
                if (! $chunk['significant']) {
                    continue;
                }

                $kept[]    = StringHelper::trimPreservingEscapeTerminator($chunk['text']);
                $valueSeen = true;

                continue;
            }

            if ($valueSeen && ! $hasValueAfter[$index]) {
                $kept[] = $chunk['text'];
            }
        }

        return implode(' ', $kept);
    }

    private static function findLoudCommentOpen(string $text, int $end): int|false
    {
        $open   = false;
        $i      = 0;
        $length = strlen($text);

        while ($i < $length) {
            if ($text[$i] === '/' && ($text[$i + 1] ?? '') === '*') {
                $close = strpos($text, '*/', $i + 2);

                if ($close === false) {
                    break;
                }

                if ($close + 2 <= $end && ltrim(substr(
                    $text,
                    $close + 2,
                    $end - $close - 2,
                ), ) === '') {
                    $open = $i;
                }

                $i = $close + 2;

                continue;
            }

            $i++;
        }

        return $open;
    }
}
