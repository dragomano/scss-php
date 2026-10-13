<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

enum Syntax: string
{
    case CSS  = 'css';
    case SASS = 'sass';
    case SCSS = 'scss';
}
