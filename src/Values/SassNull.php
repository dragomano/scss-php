<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final class SassNull implements SassValue
{
    private static ?self $instance = null;

    private function __construct() {}

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }
}
