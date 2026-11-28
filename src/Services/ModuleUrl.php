<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use function count;
use function explode;
use function ltrim;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

final class ModuleUrl
{
    public static function deriveNamespace(string $path): string
    {
        $segments = explode('/', $path);
        $basename = $segments[count($segments) - 1];
        $segments = explode('\\', $basename);
        $basename = $segments[count($segments) - 1];
        $stem     = explode('.', $basename)[0];

        return ltrim($stem, '_');
    }

    /**
     * @return array{type: 'css', raw: string}|array{type: 'sass', path: string}
     */
    public static function classifyImport(string $import): array
    {
        $raw = trim($import);

        if ($raw === '') {
            return ['type' => 'css', 'raw' => $raw];
        }

        if (self::isCssImportRaw($raw)) {
            return ['type' => 'css', 'raw' => $raw];
        }

        if ($raw[0] === '"' || $raw[0] === "'") {
            $quote        = $raw[0];
            $length       = strlen($raw);
            $closingIndex = 1;

            while ($closingIndex < $length && $raw[$closingIndex] !== $quote) {
                $closingIndex++;
            }

            if ($closingIndex >= $length) {
                return ['type' => 'css', 'raw' => $raw];
            }

            $path  = substr($raw, 1, $closingIndex - 1);
            $media = trim(substr($raw, $closingIndex + 1));

            if ($media !== '' || self::isCssImportPath($path)) {
                return ['type' => 'css', 'raw' => '"' . $path . '"' . ($media !== '' ? ' ' . $media : '')];
            }

            return ['type' => 'sass', 'path' => $path];
        }

        if (str_contains($raw, ' ')) {
            return ['type' => 'css', 'raw' => $raw];
        }

        if (self::isCssImportPath($raw)) {
            return ['type' => 'css', 'raw' => '"' . $raw . '"'];
        }

        return ['type' => 'sass', 'path' => $raw];
    }

    public static function isImportOnly(string $path): bool
    {
        $normalized = strtolower($path);

        return str_ends_with($normalized, '.import.scss') || str_ends_with(
            $normalized,
            '.import.sass',
        );
    }

    private static function isCssImportRaw(string $raw): bool
    {
        $lower = strtolower($raw);

        if (str_starts_with($lower, 'url(')) {
            return true;
        }

        if (str_starts_with($lower, 'http:' . '//') || str_starts_with($lower, 'https://')) {
            return true;
        }

        return false;
    }

    private static function isCssImportPath(string $path): bool
    {
        $lower = strtolower(trim($path));

        if ($lower === '') {
            return false;
        }

        if (str_starts_with($lower, 'http:' . '//') || str_starts_with($lower, 'https://')) {
            return true;
        }

        return str_ends_with($lower, '.css');
    }
}
