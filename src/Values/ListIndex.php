<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;

final class ListIndex
{
    public static function resolve(int $index, int $count, string $context): int
    {
        if ($count < 1) {
            throw BuiltinArgumentException::cannotOperateOnEmpty($context, 'list');
        }

        if ($index === 0) {
            throw BuiltinArgumentException::mustNotBeZero($context, 'index');
        }

        $offset = $index > 0 ? $index - 1 : $count + $index;

        if ($offset < 0 || $offset >= $count) {
            throw BuiltinArgumentException::outOfRange($context, 'index', $index);
        }

        return $offset;
    }
}
