<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;

use function array_map;
use function ksort;
use function serialize;

final readonly class ForwardCacheKeyBuilder
{
    public function __construct(private AstValueFormatterInterface $formatter) {}

    /**
     * @param array<string, AstNode> $configuration
     */
    public function build(string $path, array $configuration, Environment $env): string
    {
        if ($configuration === []) {
            return $path;
        }

        $normalized = array_map(
            fn(AstNode $value): string => $this->formatter->format($value, $env),
            $configuration,
        );

        ksort($normalized);

        return $path . "\0" . serialize($normalized);
    }
}
