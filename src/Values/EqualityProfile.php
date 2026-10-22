<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

enum EqualityProfile
{
    case Comparison;
    case MapKey;
    case ListIndex;
}
