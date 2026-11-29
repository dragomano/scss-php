<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

final class DuplicateMapKeyException extends SassException
{
    public function __construct()
    {
        parent::__construct('Duplicate key in map.');
    }
}
