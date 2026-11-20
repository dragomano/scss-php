<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

final class TooManyArgumentsException extends SassArgumentException
{
    public function __construct(int $expected, int $actual, bool $positionalOnly = false)
    {
        $kind   = $positionalOnly ? ' positional' : '';
        $suffix = $expected === 1 ? '' : 's';
        $verb   = $actual   === 1 ? 'was' : 'were';

        parent::__construct(
            "Only $expected$kind argument$suffix allowed, but $actual $verb passed.",
        );
    }
}
