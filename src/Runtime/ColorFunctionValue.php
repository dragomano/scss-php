<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Nodes\FunctionNode;

final class ColorFunctionValue extends FunctionNode
{
    public readonly ?float $originAlpha;

    /**
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @param array{0: ?float, 1: ?float, 2: ?float} $originChannels
     */
    public function __construct(
        FunctionNode $syntax,
        public readonly string $originColorSpace,
        public readonly array $originChannels,
        ?float $originAlpha,
        public readonly ?array $originSrgbChannels = null,
        public readonly ?string $literalRepresentation = null,
    ) {
        $this->originAlpha = ColorChannelDecoder::normalizeAlpha($originAlpha);

        parent::__construct(
            $syntax->name,
            $syntax->arguments,
            $syntax->line,
            $syntax->modernSyntax,
            $syntax->parenthesized,
            $syntax->dynamicName,
        );
    }
}
