<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use LogicException;
use WeakMap;

use function is_int;
use function ksort;
use function pack;
use function serialize;

use const SORT_STRING;

final class ConfigurationIdentity
{
    /** @var WeakMap<object, int> */
    private WeakMap $references;

    private int $nextReference = 0;

    public function __construct()
    {
        /** @var WeakMap<object, int> $references */
        $references = new WeakMap();
        $this->references = $references;
    }

    /** @param array<string, SassValue> $configuration */
    public function key(array $configuration): string
    {
        ksort($configuration, SORT_STRING);

        $entries = [];

        foreach ($configuration as $name => $value) {
            $entries[] = self::frame('entry', [$name, $this->project($value)]);
        }

        return self::frame('configuration', $entries);
    }

    private function project(SassValue $value, bool $allowStructure = false): string
    {
        if (! $allowStructure) {
            SassValueType::fromValue($value);
        }

        if ($value instanceof SassArgumentList) {
            $keywords = [];

            foreach ($value->keywords as $name => $keyword) {
                $keywords[] = self::frame(
                    'keyword',
                    [(string) $name, $this->project($keyword, $allowStructure)],
                );
            }

            return self::frame(
                'arglist',
                [
                    $this->projectList($value, $allowStructure),
                    self::frame('keywords', $keywords),
                ],
            );
        }

        if ($value instanceof SassList) {
            return $this->projectList($value, $allowStructure);
        }

        if ($value instanceof SassMap) {
            $pairs = [];

            foreach ($value->pairs as $pair) {
                $pairs[] = self::frame(
                    'pair',
                    [
                        $this->project($pair['key'], $allowStructure),
                        $this->project($pair['value'], $allowStructure),
                    ],
                );
            }

            return self::frame('map', $pairs);
        }

        if ($value instanceof SassColor) {
            $representation = $value->representation;

            return self::frame('color', [
                $value->space,
                self::channels($value->channels),
                self::number($value->alpha),
                self::optional($value->originColorSpace),
                $value->originSrgbChannels === null
                    ? 'n'
                    : self::channels($value->originSrgbChannels),
                $representation instanceof SassCssFunction
                    ? $this->project($representation, true)
                    : self::optional($representation),
            ]);
        }

        if ($value instanceof SassCalculation) {
            return self::frame(
                'calculation',
                [$value->name, $this->projectItems($value->arguments, true)],
            );
        }

        return match (true) {
            $value instanceof SassNull => self::frame('null', []),
            $value instanceof SassBoolean => self::frame('bool', [$value->value ? '1' : '0']),
            $value instanceof SassNumber => self::frame('number', [
                self::number($value->value), self::optional($value->unit),
                $value->isLiteral ? '1' : '0', (string) $value->parenthesized,
            ]),
            $value instanceof SassString => self::frame('string', [
                $value->value, $value->quoted ? '1' : '0', $value->isSpecialString ? '1' : '0',
            ]),
            $value instanceof SassFunctionRef => self::frame('function', [
                $value->name, self::optional($value->module), $value->css ? '1' : '0',
                $this->reference($value->capturedScope), $this->reference(
                    $value->lockedDefinition,
                ), $this->reference(
                    $value->builtinBinding,
                ),
            ]),
            $value instanceof SassMixin => self::frame('mixin', [
                $value->name, $this->reference($value->lockedDefinition), self::optional(
                    $value->builtinBinding?->value,
                ),
            ]),
            $value instanceof SassModule => self::frame(
                'module',
                [self::optional($value->builtinName), $this->reference($value->scope)],
            ),
            $value instanceof SassCssFunction => self::frame('css-function', [
                $value->name, (string) $value->parenthesized, $value->compressColor ? '1' : '0',
                $this->projectItems($value->arguments, true),
            ]),
            $value instanceof SassCalculationOperation => self::frame(
                'operation',
                [$value->operator->value,
                    $this->project($value->left, true),
                    $this->project($value->right, true),
                ],
            ),
            $value instanceof SassCalculationGroup => self::frame(
                'group',
                [(string) $value->parenthesized, $this->project($value->value, true)],
            ),
            $value instanceof SassCalculationSequence => self::frame(
                'sequence',
                [$value->separator,
                    $value->bracketed ? '1' : '0',
                    $this->projectItems($value->items, true),
                ],
            ),
            $value instanceof CalculationOperator => self::frame('operator', [$value->value]),
            $value instanceof SassSlashOperator => self::frame('slash', []),
            default => throw new LogicException(
                'Unsupported configuration value: ' . $value::class,
            ),
        };
    }

    private function projectList(SassList $value, bool $allowStructure): string
    {
        return self::frame(
            'list',
            [
                $value->separator,
                $value->bracketed ? '1' : '0',
                (string) $value->parenthesized,
                $this->projectItems(
                    $value->items,
                    $allowStructure,
                    allowSlash: true,
                ),
            ],
        );
    }

    /** @param list<SassValue> $items */
    private function projectItems(
        array $items,
        bool $allowStructure,
        bool $allowSlash = false,
    ): string {
        $fields = [];

        foreach ($items as $item) {
            $fields[] = $this->project(
                $item,
                $allowStructure || ($allowSlash && $item instanceof SassSlashOperator),
            );
        }

        return self::frame('items', $fields);
    }

    private function reference(?object $value): string
    {
        if ($value === null) {
            return 'n';
        }

        $reference = $this->references[$value] ?? null;

        if ($reference === null) {
            $reference = ++$this->nextReference;

            $this->references[$value] = $reference;
        }

        return 'r' . $reference;
    }

    /** @param array{0: ?float, 1: ?float, 2: ?float} $channels */
    private static function channels(array $channels): string
    {
        return self::frame(
            'channels',
            [
                self::number($channels[0]),
                self::number($channels[1]),
                self::number($channels[2]),
            ],
        );
    }

    private static function number(int|float|null $value): string
    {
        if ($value === null) {
            return 'n';
        }

        return is_int($value) ? 'i' . $value : 'f' . pack('E', $value);
    }

    private static function optional(?string $value): string
    {
        return $value === null ? 'n' : 's' . $value;
    }

    /** @param list<string> $fields */
    private static function frame(string $type, array $fields): string
    {
        return serialize([$type, $fields]);
    }
}
