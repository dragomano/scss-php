<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

interface VariableBindingInterface
{
    public function line(): int;

    public function isNull(): bool;
}
