<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\Support\CssNamedColors;

use function str_contains;
use function strtolower;

final readonly class NamedColorCompressor
{
    public function compress(AstNode $value): AstNode
    {
        return AstValueTransformer::map($value, function (AstNode $node): AstNode {
            if ($node instanceof ColorNode) {
                $hex = $this->resolveHex($node->value);

                return $hex === null ? $node : new ColorNode($hex);
            }

            if (! $node instanceof StringNode) {
                return $node;
            }

            if ($node->quoted || str_contains($node->value, '#{')) {
                return $node;
            }

            $hex = $this->resolveHex($node->value);

            return $hex === null ? $node : new ColorNode($hex);
        });
    }

    private function resolveHex(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return CssNamedColors::NAMED_HEX[strtolower($value)] ?? null;
    }
}
