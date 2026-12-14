<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Override;

use function abs;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function get_debug_type;
use function implode;
use function is_int;
use function round;

final class SassListModule extends AbstractModule
{
    #[Override]
    public function getName(): string
    {
        return 'list';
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
            if ($name === 'slash' && count($positional) < 2) {
                throw new BuiltinArgumentException('At least two elements are required.');
            }

            $function = BuiltinFunctionCatalog::for(self::class)->definitions[$name] ?? null;

            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $function['function']->parameters ?? null,
                variadic: $function['function']->variadic ?? false,
            )->validatedPositional();

            return match ($name) {
                'append'       => $this->append($positional, $named, $context),
                'index'        => $this->index($positional, $context),
                'is-bracketed' => $this->isBracketed($positional, $context),
                'join'         => $this->join($positional, $named, $context),
                'length'       => $this->length($positional, $context),
                'nth'          => $this->nth($positional, $context),
                'separator'    => $this->separator($positional, $context),
                'set-nth'      => $this->setNth($positional, $context),
                'slash'        => $this->slash($positional),
                'zip'          => $this->zip($positional, $context),
                default        => throw new UnknownSassFunctionException('list', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    #[BuiltinFunction(
        'append',
        ['list' => true, 'val' => true, 'separator' => false, 'bracketed' => false],
        'append',
    )]
    private function append(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedListFunction($context, 'append', $positional, $named);

        $list         = SassList::fromValue($positional[0]);
        $separatorArg = $named['separator'] ?? ($positional[2] ?? new SassString('auto'));
        $separator    = $this->resolveSeparator($separatorArg);

        return $list->append($positional[1], $separator);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('index', ['list' => true, 'value' => true], 'index')]
    private function index(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'index', $positional);

        $index = SassList::fromValue($positional[0])->indexOf($positional[1]);

        return $index === null ? SassNull::instance() : new SassNumber($index);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('is-bracketed', ['list' => true], 'is-bracketed')]
    private function isBracketed(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'is-bracketed', $positional);

        return SassBoolean::fromBool(SassList::fromValue($positional[0])->bracketed);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    #[BuiltinFunction(
        'join',
        ['list1' => true, 'list2' => true, 'separator' => false, 'bracketed' => false],
        'join',
    )]
    private function join(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedListFunction($context, 'join', $positional, $named);

        $first        = SassList::fromValue($positional[0]);
        $separatorArg = $named['separator'] ?? ($positional[2] ?? new SassString('auto'));
        $separator    = $this->resolveSeparator($separatorArg);
        $bracketedArg = $named['bracketed'] ?? ($positional[3] ?? new SassString('auto'));
        $bracketed    = $this->resolveBracketed($bracketedArg, $first->bracketed);

        return $first->join($positional[1], $separator, $bracketed);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('length', ['list' => true], 'length')]
    private function length(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'length', $positional);

        if ($positional[0] instanceof SassMap) {
            return new SassNumber(count($positional[0]->pairs));
        }

        $list = SassList::fromValue($positional[0]);

        return new SassNumber(count($list->items));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('nth', ['list' => true, 'n' => true], 'nth')]
    private function nth(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'nth', $positional);

        $list      = SassList::fromValue($positional[0]);
        $reference = $this->builtinCallReference('list.nth');
        $index     = $this->requireInteger($positional[1], $reference . ' index');

        return $list->nth($index, $reference);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('separator', ['list' => true], 'list-separator')]
    private function separator(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'separator', $positional);

        $list = SassList::fromValue($positional[0]);

        return new SassString($list->separator);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('set-nth', ['list' => true, 'n' => true, 'value' => true], 'set-nth')]
    private function setNth(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'set-nth', $positional);

        $list      = SassList::fromValue($positional[0]);
        $reference = $this->builtinCallReference('list.set-nth');
        $index     = $this->requireInteger($positional[1], $reference . ' index');

        return $list->withNth($index, $positional[2], $reference);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('slash', [], 'list-slash', variadic: true)]
    private function slash(array $positional): SassValue
    {
        return new SassList(array_values($positional), 'slash');
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('zip', [], 'zip', variadic: true)]
    private function zip(array $positional, ?BuiltinCallContext $context): SassValue
    {
        if ($positional !== []) {
            $this->warnAboutDeprecatedListFunction($context, 'zip', $positional);
        }

        return SassList::zip(...array_values($positional));
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function warnAboutDeprecatedListFunction(
        ?BuiltinCallContext $context,
        string $name,
        array $positional,
        array $named = [],
    ): void {
        if (! ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)) {
            return;
        }

        $suggestions = $this->deprecatedListSuggestion($name, $positional, $named);

        $context?->warnAboutDeprecatedBuiltinFunction(
            $this->activeBuiltinContext->builtinDisplayName ?? 'list.' . $name,
            $suggestions,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function deprecatedListSuggestion(
        string $name,
        array $positional,
        array $named,
    ): string {
        $arguments = match ($name) {
            'append'    => $this->appendSuggestionArguments($positional, $named),
            'join'      => $this->joinSuggestionArguments($positional, $named),
            'separator' => [$this->describeValue($positional[0])],
            default     => $this->describeArguments($positional),
        };

        $functionName = $name === 'separator' ? 'list.separator' : 'list.' . $name;

        return $functionName . '(' . implode(', ', $arguments) . ')';
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     * @return array<int, string>
     */
    private function appendSuggestionArguments(array $positional, array $named): array
    {
        $arguments = $this->describeArguments(array_slice($positional, 0, 2));

        if (isset($named['separator'])) {
            $arguments[] = '$separator: ' . $this->describeValue($named['separator']);
        }

        return $arguments;
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     * @return array<int, string>
     */
    private function joinSuggestionArguments(array $positional, array $named): array
    {
        $arguments = $this->describeArguments(array_slice($positional, 0, 2));

        if (isset($named['separator'])) {
            $arguments[] = '$separator: ' . $this->describeValue($named['separator']);
        }

        if (isset($named['bracketed'])) {
            $arguments[] = '$bracketed: ' . $this->describeValue($named['bracketed']);
        }

        return $arguments;
    }

    /**
     * @param array<int, SassValue> $arguments
     * @return array<int, string>
     */
    private function describeArguments(array $arguments): array
    {
        return array_map($this->describeValue(...), $arguments);
    }

    private function describeValue(SassValue $value): string
    {
        if ($value instanceof SassBoolean || $value instanceof SassNull) {
            return '';
        }

        $text = (new ValueSerializer())->serialize($value);

        return $value instanceof SassList
            && ! $value->bracketed
            && ! $value->isEmpty()
            && $value->separator !== 'space'
                ? '(' . $text . ')'
                : $text;
    }

    private function requireInteger(SassValue $value, string $context): int
    {
        if (! ($value instanceof SassNumber)) {
            throw new InvalidArgumentTypeException(
                $context,
                'an integer number',
                get_debug_type($value),
            );
        }

        if (is_int($value->value)) {
            return $value->value;
        }

        $number         = $value->value;
        $nearestInteger = (int) round($number);

        if (abs($number - (float) $nearestInteger) < 0.00000000001) {
            return $nearestInteger;
        }

        throw new InvalidArgumentTypeException(
            $context,
            'an integer number',
            get_debug_type($value),
        );
    }

    private function resolveSeparator(SassValue $separator): string
    {
        if (! ($separator instanceof SassString)) {
            throw new InvalidArgumentTypeException(
                'list separator',
                'one of: auto, comma, space, slash',
                get_debug_type($separator),
            );
        }

        return SassList::resolveSeparator($separator->value, 'auto');
    }

    private function resolveBracketed(SassValue $bracketed, bool $default): bool
    {
        if ($bracketed instanceof SassString && $bracketed->value === 'auto') {
            return $default;
        }

        if ($bracketed instanceof SassBoolean) {
            return $bracketed->value;
        }

        if ($bracketed instanceof SassNull) {
            return false;
        }

        return true;
    }
}
