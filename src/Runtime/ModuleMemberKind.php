<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

enum ModuleMemberKind: string
{
    case Variable = 'variable';
    case Function = 'function';
    case Mixin    = 'mixin';
}
