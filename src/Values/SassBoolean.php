<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final class SassBoolean implements SassValue
{
    private static ?self $trueInstance = null;

    private static ?self $falseInstance = null;

    private function __construct(public readonly bool $value) {}

    public static function fromBool(bool $value): self
    {
        if ($value) {
            return self::$trueInstance ??= new self(true);
        }

        return self::$falseInstance ??= new self(false);
    }
}
