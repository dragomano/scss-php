<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Parser\Support\CssNamedColors;

use function array_map;
use function strtolower;

final readonly class NamedColorCompressor
{
    public function __construct(private ColorValueConverter $colors = new ColorValueConverter()) {}

    public function compress(SassValue $value): SassValue
    {
        if ($value instanceof SassArgumentList) {
            return new SassArgumentList(
                array_map($this->compress(...), $value->items),
                $value->separator,
                $value->bracketed,
                array_map($this->compress(...), $value->keywords),
            );
        }

        if ($value instanceof SassList) {
            return new SassList(
                array_map($this->compress(...), $value->items),
                $value->separator,
                $value->bracketed,
                $value->parenthesized,
            );
        }

        if ($value instanceof SassCssFunction) {
            return new SassCssFunction(
                $value->name,
                array_map($this->compress(...), $value->arguments),
                $value->parenthesized,
                $value->compressColor,
            );
        }

        if ($value instanceof SassMap) {
            return new SassMap(array_map(fn(array $pair): array => [
                'key' => $this->compress($pair['key']), 'value' => $this->compress(
                    $pair['value'],
                ),
            ], $value->pairs));
        }

        $literal = $value instanceof SassColor
            ? $value->representation
            : ($value instanceof SassString && ! $value->quoted ? $value->value : null);

        $hex = is_string($literal)
            ? CssNamedColors::NAMED_HEX[strtolower($literal)] ?? null
            : null;

        return $hex === null ? $value : ($this->colors->fromLiteral($hex) ?? $value);
    }
}
