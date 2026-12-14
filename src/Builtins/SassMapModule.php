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
use Override;

use function array_diff_key;
use function array_map;
use function array_slice;
use function count;
use function implode;
use function in_array;

final class SassMapModule extends AbstractModule
{
    /** @var array<string, array<int, string>> */
    private const array VARIADIC_ARGUMENT_ERRORS = [
        'merge' => [
            1 => 'Expected $args to contain a key.',
            2 => 'Expected $args to contain a map.',
        ],
        'set' => [
            1 => 'Expected $args to contain a key.',
            2 => 'Expected $args to contain a value.',
        ],
    ];

    #[Override]
    public function getName(): string
    {
        return 'map';
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    #[Override]
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context = null,
    ): SassValue {
        $previousContext = $this->beginBuiltinCall($name, $context);

        try {
            $definition = BuiltinFunctionCatalog::for(self::class)->definitions[$name] ?? null;

            $method                   = $definition['method'] ?? null;
            $parameters               = $definition['function']->parameters ?? null;
            $hasVariadicArguments     = $definition !== null && $definition['function']->variadic;
            $requiredPositionalErrors = [];

            $isVariadicOverload = in_array(
                $method,
                ['merge', 'set'],
                true,
            )
                && $hasVariadicArguments
                && (
                    count($positional) + count($named) !== count($parameters ?? [])
                    || array_diff_key($named, $parameters ?? []) !== []
                );

            if ($isVariadicOverload) {
                $parameters = array_slice(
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

                if ($method === 'merge') {
                    $map2 = $this->asMap(
                        $binding->positional[count($binding->positional) - 1],
                        'map.merge',
                    );

                    $positional = $binding->validatedPositional();

                    return $this->merge($positional, $context, $map, $map2);
                }

                $positional = $binding->validatedPositional();

                /** @var SassValue $result */
                $result = $this->{$definition['method']}($positional, $context, $map);

                return $result;
            }

            $positional = $binding->validatedPositional();

            return match ($method) {
                'deepMerge' => $this->deepMerge($positional),
                'keys'      => $this->keys($positional, $context),
                'values'    => $this->values($positional, $context),
                default     => throw new UnknownSassFunctionException('map', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('deep-merge', ['map1' => true, 'map2' => true])]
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
    #[BuiltinFunction('deep-remove', ['map' => true, 'key' => true], variadic: true)]
    private function deepRemove(
        array $positional,
        ?BuiltinCallContext $context,
        SassMap $map,
    ): SassValue {
        return $map->withoutPath($positional[1], ...array_slice($positional, 2));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('get', ['map' => true, 'key' => true], 'map-get', variadic: true)]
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
    #[BuiltinFunction('has-key', ['map' => true, 'key' => true], 'map-has-key', variadic: true)]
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
    #[BuiltinFunction('keys', ['map' => true], 'map-keys')]
    private function keys(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedMapFunction($context, 'keys', $positional);

        $map = $this->asMap($positional[0], 'map.keys');

        return $map->keys();
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction(
        'merge',
        ['map1' => true, 'map2' => true],
        'map-merge',
        variadic: true,
    )]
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
    #[BuiltinFunction('remove', ['map' => true, 'key' => false], 'map-remove', variadic: true)]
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
    #[BuiltinFunction(
        'set',
        ['map' => true, 'key' => true, 'value' => true],
        'map-set',
        variadic: true,
    )]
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
    #[BuiltinFunction('values', ['map' => true], 'map-values')]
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
