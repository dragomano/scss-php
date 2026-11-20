<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

final class DuplicateArgumentException extends SassArgumentException
{
    public function __construct(string $name)
    {
        parent::__construct("Argument \$$name was passed both by position and by name.");
    }
}
