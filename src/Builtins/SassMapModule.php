<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\AstValueDescriber;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use Bugo\SCSS\Values\ValueEquality;

use function array_diff_key;
use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function in_array;

final class SassMapModule extends AbstractModule
{
    private const FUNCTIONS = [
        'deep-merge',
        'deep-remove',
        'get',
        'has-key',
        'keys',
        'merge',
        'remove',
        'set',
        'values',
    ];

    private const GLOBAL_ALIASES = [
        'map-get'     => 'get',
        'map-has-key' => 'has-key',
        'map-keys'    => 'keys',
        'map-merge'   => 'merge',
        'map-remove'  => 'remove',
        'map-set'     => 'set',
        'map-values'  => 'values',
    ];

    /**
     * @var array<string, array<string, bool>>
     */
    private const PARAMETERS = [
        'deep-merge'  => ['map1' => true, 'map2' => true],
        'deep-remove' => ['map' => true, 'key' => true],
        'get'         => ['map' => true, 'key' => true],
        'has-key'     => ['map' => true, 'key' => true],
        'keys'        => ['map' => true],
        'merge'       => ['map1' => true, 'map2' => true],
        'remove'      => ['map' => true, 'key' => false],
        'set'         => ['map' => true, 'key' => true, 'value' => true],
        'values'      => ['map' => true],
    ];

    /** @var array<string, array<int, string>> */
    private const VARIADIC_ARGUMENT_ERRORS = [
        'merge' => [
            1 => 'Expected $args to contain a key.',
            2 => 'Expected $args to contain a map.',
        ],
        'set' => [
            1 => 'Expected $args to contain a key.',
            2 => 'Expected $args to contain a value.',
        ],
    ];

    public function getName(): string
    {
        return 'map';
    }

    public function getFunctions(): array
    {
        return self::FUNCTIONS;
    }

    public function getGlobalAliases(): array
    {
        return $this->globalAliases([], self::GLOBAL_ALIASES);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context = null,
    ): SassValue {
        $previousContext = $this->beginBuiltinCall($name, $context);

        try {
            $parameters = self::PARAMETERS[$name] ?? null;

            $hasVariadicArguments = in_array(
                $name,
                ['deep-remove', 'get', 'has-key', 'merge', 'remove', 'set'],
                true,
            );

            $requiredPositionalErrors = [];

            $isVariadicOverload = in_array($name, ['merge', 'set'], true)
                && (
                    count($positional) + count($named) !== count($parameters ?? [])
                    || array_diff_key($named, $parameters ?? []) !== []
                );

            if ($isVariadicOverload) {
                $parameters               = array_slice($parameters ?? [], 0, 1, true);
                $requiredPositionalErrors = self::VARIADIC_ARGUMENT_ERRORS[$name];
            }

            $binding = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters ?? [],
                $parameters === null || $hasVariadicArguments
                    ? null
                    : count($parameters),
            );

            if ($hasVariadicArguments) {
                $map = $this->asMap($binding->positional[0], 'map.' . $name);

                foreach ($requiredPositionalErrors as $position => $message) {
                    if (! isset($positional[$position])) {
                        throw new BuiltinArgumentException($message);
                    }
                }

                if ($name === 'merge') {
                    $map2 = $this->asMap(
                        $binding->positional[count($binding->positional) - 1],
                        'map.merge',
                    );

                    $positional = $binding->validatedPositional();

                    return $this->merge($positional, $context, $map, $map2);
                }

                $positional = $binding->validatedPositional();

                return match ($name) {
                    'deep-remove' => $this->deepRemove($positional, $map),
                    'get'         => $this->get($positional, $context, $map),
                    'has-key'     => $this->hasKey($positional, $context, $map),
                    'remove'      => $this->remove($positional, $context, $map),
                    'set'         => $this->set($positional, $context, $map),
                };
            }

            $positional = $binding->validatedPositional();

            return match ($name) {
                'deep-merge'  => $this->deepMerge($positional),
                'keys'        => $this->keys($positional, $context),
                'values'      => $this->values($positional, $context),
                default       => throw new UnknownSassFunctionException('map', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deepMerge(array $positional): SassValue
    {
        $map1 = $positional[0];
        $map2 = $positional[1];

        return $this->deepMergeMaps(
            $this->asMap($map1, 'map.deep-merge'),
            $this->asMap($map2, 'map.deep-merge'),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deepRemove(array $positional, SassMap $map): SassValue
    {
        return $this->removeNested(
            $map,
            array_slice($positional, 1),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function get(
        array $positional,
        ?BuiltinCallContext $context,
        SassMap $map,
    ): SassValue {
        $this->warnAboutDeprecatedMapFunction($context, 'get', $positional);

        $current = $map;
        $lastKey = $positional[1];

        foreach (array_slice($positional, 2) as $key) {
            $value = $this->findByKey($current, $lastKey);

            if ($value === null) {
                return SassNull::instance();
            }

            if (! ($value instanceof SassMap)) {
                return SassNull::instance();
            }

            $current = $value;
            $lastKey = $key;
        }

        return $this->findByKey($current, $lastKey) ?? SassNull::instance();
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function hasKey(
        array $positional,
        ?BuiltinCallContext $context,
        SassMap $map,
    ): SassValue {
        $this->warnAboutDeprecatedMapFunction($context, 'has-key', $positional);

        $value = $this->get($positional, null, $map);

        return SassBoolean::fromBool(! ($value instanceof SassNull));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function keys(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedMapFunction($context, 'keys', $positional);

        $map = $this->asMap($positional[0], 'map.keys');

        return new SassList(array_map(
            fn(array $pair): SassValue => $pair['key'],
            $map->pairs,
        ), 'comma');
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function merge(
        array $positional,
        ?BuiltinCallContext $context,
        SassMap $map1,
        SassMap $map2,
    ): SassValue {
        $argumentCount = count($positional);

        $this->warnAboutDeprecatedMapFunction($context, 'merge', $positional);

        if ($argumentCount === 2) {
            return $this->mergeTwo($map1, $map2);
        }

        $path = array_slice($positional, 1, -1);

        return $this->modifyNested(
            $map1,
            $path,
            function (SassValue $existing) use ($map2): SassMap {
                if ($existing instanceof SassMap) {
                    return $this->mergeTwo($existing, $map2);
                }

                return $map2;
            },
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function remove(
        array $positional,
        ?BuiltinCallContext $context,
        SassMap $map,
    ): SassValue {
        $this->warnAboutDeprecatedMapFunction($context, 'remove', $positional);

        if (count($positional) === 1) {
            return $map;
        }

        $removeKeys = array_slice($positional, 1);

        $result = array_filter(
            $map->pairs,
            function (array $pair) use ($removeKeys): bool {
                foreach ($removeKeys as $removeKey) {
                    if (ValueEquality::equals($pair['key'], $removeKey, EqualityProfile::MapKey)) {
                        return false;
                    }
                }

                return true;
            },
        );

        return new SassMap(array_values($result));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function set(
        array $positional,
        ?BuiltinCallContext $context,
        SassMap $map,
    ): SassValue {
        $this->warnAboutDeprecatedMapFunction($context, 'set', $positional);

        $value = $positional[count($positional) - 1];
        $path  = array_slice($positional, 1, -1);

        return $this->modifyNested($map, $path, fn(SassValue $existing) => $value);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function values(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedMapFunction($context, 'values', $positional);

        $map = $this->asMap($positional[0], 'map.values');

        return new SassList(array_map(
            fn(array $pair): SassValue => $pair['value'],
            $map->pairs,
        ), 'comma');
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function warnAboutDeprecatedMapFunction(
        ?BuiltinCallContext $context,
        string $name,
        array $positional,
    ): void {
        if (! ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)) {
            return;
        }

        $suggestions = $this->deprecatedMapSuggestion($name, $positional);

        $context?->warnAboutDeprecatedBuiltinFunction(
            $this->activeBuiltinContext->builtinDisplayName ?? 'map.' . $name,
            $suggestions,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deprecatedMapSuggestion(string $name, array $positional): string
    {
        $rawArguments = $this->activeBuiltinContext?->rawPositionalArguments();

        $arguments = $rawArguments === null
            ? array_map((new ValueSerializer())->serialize(...), $positional)
            : AstValueDescriber::describeArguments($rawArguments);

        return 'map.'
            . $name
            . '('
            . implode(', ', $arguments)
            . ')';
    }

    private function mergeTwo(SassMap $left, SassMap $right): SassMap
    {
        $result = [];

        foreach ($left->pairs as $pair) {
            $result[] = $pair;
        }

        foreach ($right->pairs as $rightPair) {
            $replaced = false;

            foreach ($result as $idx => $existing) {
                if (
                    ValueEquality::equals(
                        $existing['key'],
                        $rightPair['key'],
                        EqualityProfile::MapKey,
                    )
                ) {
                    $result[$idx] = ['key' => $existing['key'], 'value' => $rightPair['value']];
                    $replaced     = true;

                    break;
                }
            }

            if (! $replaced) {
                $result[] = $rightPair;
            }
        }

        return new SassMap($result);
    }

    private function deepMergeMaps(SassMap $left, SassMap $right): SassMap
    {
        $result = [];

        foreach ($left->pairs as $pair) {
            $result[] = $pair;
        }

        foreach ($right->pairs as $rightPair) {
            $matched = false;

            foreach ($result as $idx => $existing) {
                if (
                    ValueEquality::equals(
                        $existing['key'],
                        $rightPair['key'],
                        EqualityProfile::MapKey,
                    )
                ) {
                    if (
                        $existing['value'] instanceof SassMap
                        && $rightPair['value'] instanceof SassMap
                    ) {
                        $result[$idx] = [
                            'key'   => $existing['key'],
                            'value' => $this->deepMergeMaps(
                                $existing['value'],
                                $rightPair['value'],
                            ),
                        ];
                    } elseif (
                        $existing['value'] instanceof SassMap
                        && $rightPair['value'] instanceof SassList
                        && $rightPair['value']->items === []
                        && ! $rightPair['value']->bracketed
                    ) {
                        $result[$idx] = $existing;
                    } else {
                        $result[$idx] = [
                            'key'   => $existing['key'],
                            'value' => $rightPair['value'],
                        ];
                    }

                    $matched = true;

                    break;
                }
            }

            if (! $matched) {
                $result[] = $rightPair;
            }
        }

        return new SassMap($result);
    }

    /**
     * @param array<int, SassValue> $path
     */
    private function removeNested(SassMap $map, array $path): SassMap
    {
        $key   = $path[0];
        $tail  = array_slice($path, 1);
        $pairs = $map->pairs;

        foreach ($pairs as $idx => $pair) {
            if (! ValueEquality::equals($pair['key'], $key, EqualityProfile::MapKey)) {
                continue;
            }

            if ($tail === []) {
                unset($pairs[$idx]);

                return new SassMap(array_values($pairs));
            }

            if ($pair['value'] instanceof SassMap) {
                $pairs[$idx] = [
                    'key'   => $pair['key'],
                    'value' => $this->removeNested($pair['value'], $tail),
                ];

                return new SassMap($pairs);
            }

            return $map;
        }

        return $map;
    }

    /**
     * @param array<int, SassValue> $path
     * @param callable(SassValue): SassValue $modify
     */
    private function modifyNested(SassMap $map, array $path, callable $modify): SassMap
    {
        $key   = $path[0];
        $tail  = array_slice($path, 1);
        $pairs = $map->pairs;

        foreach ($pairs as $idx => $pair) {
            if (ValueEquality::equals($pair['key'], $key, EqualityProfile::MapKey)) {
                if ($tail === []) {
                    $pairs[$idx] = [
                        'key'   => $pair['key'],
                        'value' => $modify($pair['value']),
                    ];

                    return new SassMap($pairs);
                }

                if ($pair['value'] instanceof SassMap) {
                    $pairs[$idx] = [
                        'key'   => $pair['key'],
                        'value' => $this->modifyNested($pair['value'], $tail, $modify),
                    ];

                    return new SassMap($pairs);
                }

                $pairs[$idx] = [
                    'key'   => $pair['key'],
                    'value' => $this->modifyNested(new SassMap([]), $tail, $modify),
                ];

                return new SassMap($pairs);
            }
        }

        if ($tail === []) {
            $pairs[] = ['key' => $key, 'value' => $modify(new SassMap([]))];

            return new SassMap($pairs);
        }

        $pairs[] = [
            'key'   => $key,
            'value' => $this->modifyNested(new SassMap([]), $tail, $modify),
        ];

        return new SassMap($pairs);
    }

    private function findByKey(SassMap $map, SassValue $key): ?SassValue
    {
        foreach ($map->pairs as $pair) {
            if (ValueEquality::equals($pair['key'], $key, EqualityProfile::MapKey)) {
                return $pair['value'];
            }
        }

        return null;
    }

    private function asMap(SassValue $value, string $context): SassMap
    {
        if ($value instanceof SassList && $value->items === [] && ! $value->bracketed) {
            return new SassMap([]);
        }

        if (! ($value instanceof SassMap)) {
            throw new InvalidArgumentTypeException(
                $this->builtinErrorContext($context),
                'map',
                SassValueType::diagnosticName($value),
            );
        }

        return $value;
    }
}
