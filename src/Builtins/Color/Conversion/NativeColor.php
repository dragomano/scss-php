<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Conversion;

final readonly class NativeColor
{
    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     */
    public function __construct(
        public string $space,
        public array $channels,
        public ?float $alpha,
        public ?array $originSrgbChannels = null,
    ) {}
}
