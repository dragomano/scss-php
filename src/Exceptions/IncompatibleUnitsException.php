<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Values\SassNumber;

final class IncompatibleUnitsException extends SassException
{
    public function __construct(string $left, string $right, ?string $message = null)
    {
        parent::__construct($message ?? "$left and $right have incompatible units.");
    }

    public static function functionArguments(string $function): self
    {
        return new self('', '', "$function arguments must have compatible units.");
    }

    public static function forNumbers(SassNumber $left, SassNumber $right): self
    {
        $serializer = new NumberSerializer();

        return new self($serializer->serialize($left), $serializer->serialize($right));
    }
}
