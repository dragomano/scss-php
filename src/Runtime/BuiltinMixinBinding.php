<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

enum BuiltinMixinBinding: string
{
    case Apply   = 'apply';
    case Css     = 'css';
    case LoadCss = 'load-css';

    /** @return list<string> */
    public function parameterNames(): array
    {
        return match ($this) {
            self::Apply   => ['mixin'],
            self::Css     => ['module'],
            self::LoadCss => ['url', 'with'],
        };
    }
}
