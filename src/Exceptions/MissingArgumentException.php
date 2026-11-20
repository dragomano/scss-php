<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

final class MissingArgumentException extends SassArgumentException
{
    public function __construct(string $name)
    {
        parent::__construct("Missing argument \$$name.");
    }
}
