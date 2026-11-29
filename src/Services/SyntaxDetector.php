<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidSyntaxException;
use Bugo\SCSS\Parser\Syntax;

use function pathinfo;
use function str_contains;
use function strtolower;

use const PATHINFO_EXTENSION;

final class SyntaxDetector
{
    public static function detect(string $path, string $content = ''): Syntax
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($ext === Syntax::CSS->value) {
            return Syntax::CSS;
        }

        if ($ext === Syntax::SASS->value) {
            return Syntax::SASS;
        }

        if ($ext === Syntax::SCSS->value) {
            return Syntax::SCSS;
        }

        if ($ext === '') {
            // If no content provided, default to SCSS for backward compatibility
            if ($content === '') {
                return Syntax::SCSS;
            }

            // Detect from content: if contains '{', assume SCSS, else SASS
            if (str_contains($content, '{')) {
                return Syntax::SCSS;
            }

            return Syntax::SASS;
        }

        throw InvalidSyntaxException::cannotDetectFromPath($path);
    }
}
