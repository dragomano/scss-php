<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\ListIndex;
use Bugo\SCSS\Values\NumberComparison;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueEquality;

use function abs;
use function array_map;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function get_debug_type;
use function implode;
use function in_array;
use function is_int;
use function round;

final class SassListModule extends AbstractModule
{
    private const FUNCTIONS = [
        'append',
        'index',
        'is-bracketed',
        'join',
        'length',
        'nth',
        'separator',
        'set-nth',
        'slash',
        'zip',
    ];

    private const GLOBAL_FUNCTIONS = [
        'append',
        'index',
        'is-bracketed',
        'join',
        'length',
        'nth',
        'set-nth',
        'zip',
    ];

    private const GLOBAL_ALIASES = [
        'list-separator' => 'separator',
        'list-slash'     => 'slash',
    ];

    /**
     * @var array<string, array<string, bool>>
     */
    private const PARAMETERS = [
        'append'       => ['list' => true, 'val' => true, 'separator' => false, 'bracketed' => false],
        'index'        => ['list' => true, 'value' => true],
        'is-bracketed' => ['list' => true],
        'join'         => ['list1' => true, 'list2' => true, 'separator' => false, 'bracketed' => false],
        'length'       => ['list' => true],
        'nth'          => ['list' => true, 'n' => true],
        'separator'    => ['list' => true],
        'set-nth'      => ['list' => true, 'n' => true, 'value' => true],
        'slash'        => [],
        'zip'          => [],
    ];

    public function getName(): string
    {
        return 'list';
    }

    public function getFunctions(): array
    {
        return self::FUNCTIONS;
    }

    public function getGlobalAliases(): array
    {
        return $this->globalAliases(self::GLOBAL_FUNCTIONS, self::GLOBAL_ALIASES);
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
            if ($name === 'slash' && count($positional) < 2) {
                throw new BuiltinArgumentException('At least two elements are required.');
            }

            $parameters = self::PARAMETERS[$name] ?? null;
            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters ?? [],
                $parameters === null || in_array($name, ['slash', 'zip'], true)
                    ? null
                    : count($parameters),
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
    private function append(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedListFunction($context, 'append', $positional, $named);

        $list         = $this->asList($positional[0]);
        $separatorArg = $named['separator'] ?? ($positional[2] ?? new SassString('auto'));
        $separator    = $this->resolveSeparator($separatorArg, $list->separator);

        $items   = $list->items;
        $items[] = $positional[1];

        return new SassList($items, $separator, $list->bracketed);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function index(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'index', $positional);

        $list   = $this->asList($positional[0]);
        $needle = $positional[1];

        foreach ($list->items as $index => $item) {
            if ($item instanceof SassNumber && $needle instanceof SassNumber) {
                if (
                    NumberComparison::equals(
                        new SassNumber($item->value, $item->unit),
                        new SassNumber($needle->value, $needle->unit),
                        EqualityProfile::ListIndex,
                    )
                ) {
                    return new SassNumber($index + 1);
                }

                continue;
            }

            if (ValueEquality::equals($item, $needle, EqualityProfile::MapKey)) {
                return new SassNumber($index + 1);
            }
        }

        return SassNull::instance();
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function isBracketed(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'is-bracketed', $positional);

        return SassBoolean::fromBool($this->asList($positional[0])->bracketed);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function join(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedListFunction($context, 'join', $positional, $named);

        $first  = $this->asList($positional[0]);
        $second = $this->asList($positional[1]);

        $separatorArg = $named['separator'] ?? ($positional[2] ?? new SassString('auto'));

        $separator = $this->resolveSeparator(
            $separatorArg,
            SassList::joinSeparator(
                $first->separator,
                count($first->items),
                $second->separator,
            ),
        );

        $bracketedArg = $named['bracketed'] ?? ($positional[3] ?? new SassString('auto'));
        $bracketed    = $this->resolveBracketed($bracketedArg, $first->bracketed);

        return new SassList(array_merge($first->items, $second->items), $separator, $bracketed);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function length(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'length', $positional);

        if ($positional[0] instanceof SassMap) {
            return new SassNumber(count($positional[0]->pairs));
        }

        $list = $this->asList($positional[0]);

        return new SassNumber(count($list->items));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function nth(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'nth', $positional);

        $list = $this->asList($positional[0]);

        $index = $this->requireInteger(
            $positional[1],
            $this->builtinCallReference('list.nth') . ' index',
        );

        $offset = ListIndex::resolve(
            $index,
            count($list->items),
            $this->builtinCallReference('list.nth'),
        );

        return $list->items[$offset];
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function separator(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'separator', $positional);

        $list = $this->asList($positional[0]);

        return new SassString($list->separator);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function setNth(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedListFunction($context, 'set-nth', $positional);

        $list = $this->asList($positional[0]);

        $index = $this->requireInteger(
            $positional[1],
            $this->builtinCallReference('list.set-nth') . ' index',
        );

        $offset = ListIndex::resolve(
            $index,
            count($list->items),
            $this->builtinCallReference('list.set-nth'),
        );

        $items = $list->items;

        $items[$offset] = $positional[2];

        return new SassList(array_values($items), $list->separator, $list->bracketed);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function slash(array $positional): SassValue
    {
        return new SassList(array_values($positional), 'slash');
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function zip(array $positional, ?BuiltinCallContext $context): SassValue
    {
        if (count($positional) < 1) {
            return new SassList([], 'comma');
        }

        $this->warnAboutDeprecatedListFunction($context, 'zip', $positional);

        $lists = array_map($this->asList(...), $positional);
        $size  = count($lists[0]->items);

        foreach ($lists as $list) {
            if (count($list->items) < $size) {
                $size = count($list->items);
            }
        }

        $zipped = [];

        for ($i = 0; $i < $size; $i++) {
            $row = [];

            foreach ($lists as $list) {
                $row[] = $list->items[$i];
            }

            $zipped[] = new SassList($row, 'space');
        }

        return new SassList($zipped, 'comma');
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

    private function asList(SassValue $value): SassList
    {
        if ($value instanceof SassArgumentList) {
            return new SassList($value->items, $value->separator, $value->bracketed);
        }

        if ($value instanceof SassList) {
            return $value;
        }

        if ($value instanceof SassMap) {
            if ($value->pairs === []) {
                return new SassList([], 'space');
            }

            $items = array_map(
                static fn($pair): SassList => new SassList([$pair['key'], $pair['value']]),
                $value->pairs,
            );

            return new SassList($items, 'comma');
        }

        return new SassList([$value], 'space');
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
            && $value->items !== []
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

    private function resolveSeparator(SassValue $separator, string $default): string
    {
        if (! ($separator instanceof SassString)) {
            throw new InvalidArgumentTypeException(
                'list separator',
                'one of: auto, comma, space, slash',
                get_debug_type($separator),
            );
        }

        return SassList::resolveSeparator($separator->value, $default);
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
