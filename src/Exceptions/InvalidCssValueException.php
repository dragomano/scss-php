<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

final class InvalidCssValueException extends SassArgumentException
{
    public static function keywordArguments(): self
    {
        return new self("Plain CSS functions don't support keyword arguments.");
    }
}
