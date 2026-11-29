<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\AstValueDescriber;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;

use function array_diff_key;
use function array_map;
use function array_slice;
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

            $isVariadicOverload = in_array(
                $name,
                ['merge', 'set'],
                true,
            )
                && (
                    count($positional) + count($named) !== count($parameters ?? [])
                    || array_diff_key($named, $parameters ?? []) !== []
                );

            if ($isVariadicOverload) {
                $parameters               = array_slice(
                    $parameters ?? [],
                    0,
                    1,
                    true,
                );
                $requiredPositionalErrors = self::VARIADIC_ARGUMENT_ERRORS[$name];
            }

            $binding = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters,
                variadic: $hasVariadicArguments,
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

        return $this->asMap($map1, 'map.deep-merge')->deepMerge(
            $this->asMap($map2, 'map.deep-merge'),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deepRemove(array $positional, SassMap $map): SassValue
    {
        return $map->withoutPath($positional[1], ...array_slice($positional, 2));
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

        return $map->getPath(
            $positional[1],
            ...array_slice($positional, 2),
        ) ?? SassNull::instance();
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

        return SassBoolean::fromBool(
            $map->hasPath($positional[1], ...array_slice($positional, 2)),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function keys(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedMapFunction($context, 'keys', $positional);

        $map = $this->asMap($positional[0], 'map.keys');

        return $map->keys();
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
            return $map1->merge($map2);
        }

        return $map1->mergeAt(
            $map2,
            $positional[1],
            ...array_slice(
                $positional,
                2,
                -1,
            ),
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

        return $map->withoutKeys(...array_slice($positional, 1));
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

        return $map->withPathValue(
            $value,
            $positional[1],
            ...array_slice(
                $positional,
                2,
                -1,
            ),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function values(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedMapFunction($context, 'values', $positional);

        $map = $this->asMap($positional[0], 'map.values');

        return $map->values();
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

    private function asMap(SassValue $value, string $context): SassMap
    {
        if ($value instanceof SassList && $value->isEmptyAndUnbracketed()) {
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
