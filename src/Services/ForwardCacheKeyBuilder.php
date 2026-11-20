<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;

use function array_map;
use function ksort;
use function serialize;

final readonly class ForwardCacheKeyBuilder
{
    public function __construct(private ValueSerializerInterface $serializer, private Style $style) {}

    /**
     * @param array<string, SassValue> $configuration
     */
    public function build(string $path, array $configuration): string
    {
        if ($configuration === []) {
            return $path;
        }

        $normalized = array_map(
            fn(SassValue $value): string => $value instanceof SassNull ? '' : $this->serializer->serialize($value, $this->style),
            $configuration,
        );

        ksort($normalized);

        return $path . "\0" . serialize($normalized);
    }
}
