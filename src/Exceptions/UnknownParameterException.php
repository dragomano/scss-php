<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

use function array_pop;
use function implode;

final class UnknownParameterException extends SassArgumentException
{
    public function __construct(string $first, string ...$others)
    {
        $message = "No parameter named \$$first.";

        if ($others !== []) {
            $last    = array_pop($others);
            $names   = implode(', $', [$first, ...$others]);
            $message = "No parameters named \$$names or \$$last.";
        }

        parent::__construct($message);
    }
}
