<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Values\SassValue;

use function array_is_list;
use function count;
use function ksort;

final class BuiltinArgumentBinder
{
    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     * @param array<string, bool>|null $parameters
     */
    public static function bind(
        array $positional,
        array $named,
        ?array $parameters,
        bool $variadic = false,
    ): BuiltinArgumentBinding {
        if (
            $named === []
            && $parameters !== null
            && count($positional) === count($parameters)
            && array_is_list($positional)
        ) {
            return new BuiltinArgumentBinding($positional, []);
        }

        $merged  = $positional;
        $known   = [];
        $unknown = [];

        foreach ($named as $key => $value) {
            $name = (string) $key;

            if (! isset($parameters[$name])) {
                $unknown[] = $name;

                continue;
            }

            $known[$name] ??= $value;
        }

        $index = 0;

        foreach ($parameters ?? [] as $name => $isRequired) {
            if (isset($known[$name])) {
                if (isset($positional[$index])) {
                    throw new DuplicateArgumentException($name);
                }

                $merged[$index] = $known[$name];
            } elseif ($isRequired && ! isset($positional[$index])) {
                throw new MissingArgumentException($name);
            }

            $index++;
        }

        $maximumArguments = $parameters === null || $variadic ? null : count($parameters);

        if ($maximumArguments !== null && count($positional) > $maximumArguments) {
            throw new TooManyArgumentsException(
                $maximumArguments,
                count($positional),
                $named !== [],
            );
        }

        if ($named !== []) {
            ksort($merged);
        }

        return new BuiltinArgumentBinding($merged, $unknown);
    }
}
