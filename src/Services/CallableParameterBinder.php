<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassValue;

use function array_diff_key;
use function array_keys;
use function array_map;
use function array_slice;
use function count;
use function strval;

final readonly class CallableParameterBinder
{
    /**
     * @param array<int, ArgumentNode> $parameters
     * @param array<int, SassValue> $resolvedPositional
     * @param array<array-key, SassValue> $resolvedNamed
     * @param callable(AstNode): SassValue $resolveDefault
     */
    public function bind(
        array $parameters,
        array $resolvedPositional,
        array $resolvedNamed,
        Scope $scope,
        callable $resolveDefault,
        string $restSeparator = 'comma',
    ): ?SassArgumentList {
        $parameterNameSet = [];
        $hasRest          = false;

        $parameterNames = [];
        $defaults       = [];

        foreach ($parameters as $index => $parameter) {
            $parameterName          = NameNormalizer::normalize($parameter->name);
            $parameterNames[$index] = $parameterName;

            if ($parameter->rest) {
                $hasRest = true;

                continue;
            }

            if ($resolvedNamed !== []) {
                $parameterNameSet[$parameterName] = true;
            }

            $hasNamed      = isset($resolvedNamed[$parameterName]);
            $hasPositional = isset($resolvedPositional[$index]);

            if ($hasNamed && $hasPositional) {
                throw new DuplicateArgumentException($parameter->name);
            }

            if ($hasNamed || $hasPositional) {
                continue;
            }

            if ($parameter->defaultValue === null) {
                throw new MissingArgumentException($parameter->name);
            }

            $defaults[$index] = $parameter->defaultValue;
        }

        $unmatchedNamed = $resolvedNamed === []
            ? []
            : array_diff_key($resolvedNamed, $parameterNameSet);

        if (! $hasRest) {
            $maximum = count($parameters);
            $actual  = count($resolvedPositional);

            if ($actual > $maximum) {
                throw new TooManyArgumentsException($maximum, $actual, $resolvedNamed !== []);
            }

            if ($unmatchedNamed !== []) {
                throw new UnknownParameterException(
                    ...array_map(strval(...), array_keys($unmatchedNamed)),
                );
            }
        }

        $rest = null;

        foreach ($parameters as $index => $parameter) {
            $parameterName = $parameterNames[$index];

            if (! $parameter->rest && isset($resolvedNamed[$parameterName])) {
                $scope->setVariableLocal($parameterName, $resolvedNamed[$parameterName]);

                continue;
            }

            if (! $parameter->rest && isset($resolvedPositional[$index])) {
                $scope->setVariableLocal($parameterName, $resolvedPositional[$index]);

                continue;
            }

            if ($parameter->rest) {
                $rest = new SassArgumentList(
                    array_slice($resolvedPositional, $index),
                    $restSeparator,
                    false,
                    $unmatchedNamed,
                );

                $scope->setVariableLocal($parameterName, $rest);

                continue;
            }

            $scope->setVariableLocal($parameterName, $resolveDefault($defaults[$index]));
        }

        return $rest;
    }
}
