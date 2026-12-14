<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Override;

final readonly class RawChunk implements OutputChunk
{
    public function __construct(private string $content) {}

    #[Override]
    public function content(): string
    {
        return $this->content;
    }
}
