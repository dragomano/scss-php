<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\AstValueDescriber;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\StringOperations;

use function array_map;
use function count;
use function floor;
use function implode;
use function is_infinite;
use function is_int;
use function is_nan;
use function strtolower;
use function strtoupper;

final class SassStringModule extends AbstractModule
{
    private const FUNCTIONS = [
        'index',
        'insert',
        'length',
        'quote',
        'slice',
        'split',
        'to-lower-case',
        'to-upper-case',
        'unique-id',
        'unquote',
    ];

    private const GLOBAL_FUNCTIONS = [
        'quote',
        'to-lower-case',
        'to-upper-case',
        'unique-id',
        'unquote',
    ];

    private const GLOBAL_ALIASES = [
        'str-index'  => 'index',
        'str-insert' => 'insert',
        'str-length' => 'length',
        'str-slice'  => 'slice',
    ];

    /**
     * @var array<string, array<string, bool>>
     */
    private const PARAMETERS = [
        'index'         => ['string' => true, 'substring' => true],
        'insert'        => ['string' => true, 'insert' => true, 'index' => true],
        'length'        => ['string' => true],
        'quote'         => ['string' => true],
        'slice'         => ['string' => true, 'start-at' => true, 'end-at' => false],
        'split'         => ['string' => true, 'separator' => true, 'limit' => false],
        'to-lower-case' => ['string' => true],
        'to-upper-case' => ['string' => true],
        'unique-id'     => [],
        'unquote'       => ['string' => true],
    ];

    private int $uniqueId = 0;

    public function getName(): string
    {
        return 'string';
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
            $parameters = self::PARAMETERS[$name] ?? null;
            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters ?? [],
                $parameters === null
                    ? null
                    : count($parameters),
            )->validatedPositional();

            return match ($name) {
                'index'         => $this->index($positional, $context),
                'insert'        => $this->insert($positional, $context),
                'length'        => $this->length($positional, $context),
                'quote'         => $this->quote($positional, $context),
                'slice'         => $this->slice($positional, $context),
                'split'         => $this->split($positional, $named, $context),
                'to-lower-case' => $this->toLowerCase($positional, $context),
                'to-upper-case' => $this->toUpperCase($positional, $context),
                'unique-id'     => $this->uniqueId($context),
                'unquote'       => $this->unquote($positional, $context),
                default         => throw new UnknownSassFunctionException('string', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function insert(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'insert', $positional);

        $string = $this->requireStringArg($positional, 0, 'string.insert');
        $insert = $this->requireStringArg($positional, 1, 'string.insert');
        $index  = $this->requireIntegerArg($positional, 2, 'string.insert');

        $source = $positional[0];

        return new SassString(
            StringOperations::insert($string, $insert, $index),
            $source instanceof SassString && $source->quoted,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function index(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'index', $positional);

        $string    = $this->requireStringArg($positional, 0, 'string.index');
        $substring = $this->requireStringArg($positional, 1, 'string.index');
        $index     = StringOperations::index($string, $substring);

        return $index === null ? SassNull::instance() : new SassNumber($index);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function length(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'length', $positional);

        $value = $this->requireStringArg($positional, 0, 'string.length');

        return new SassNumber(StringOperations::length($value));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function quote(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'quote', $positional);

        return new SassString(
            $this->requireStringArg($positional, 0, 'string.quote'),
            true,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function slice(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'slice', $positional);

        $string = $this->requireStringArg($positional, 0, 'string.slice');
        $start  = $this->requireIntegerArg($positional, 1, 'string.slice');

        $end = isset($positional[2])
            ? $this->requireIntegerArg($positional, 2, 'string.slice')
            : -1;

        $source = $positional[0];

        return new SassString(
            StringOperations::slice($string, $start, $end),
            $source instanceof SassString && $source->quoted,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function split(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedStringFunction($context, 'split', $positional);

        $inputNode = $positional[0];
        $quoted    = ($inputNode instanceof SassString && $inputNode->quoted);
        $string    = $this->requireStringArg($positional, 0, 'string.split');
        $separator = $this->requireStringArg($positional, 1, 'string.split');
        $limitNode = $named['limit'] ?? ($positional[2] ?? null);

        $limit = null;

        if ($limitNode !== null) {
            $limit = $limitNode instanceof SassNumber ? $limitNode->value : null;

            if (! is_int($limit)) {
                throw new MissingFunctionArgumentsException(
                    $this->builtinErrorContext('string.split'),
                    'an integer argument',
                );
            }
        }

        $parts = StringOperations::split(
            $string,
            $separator,
            $limit,
            $this->builtinCallReference('string.split'),
        );

        return new SassList(
            array_map(fn(string $part): SassValue => new SassString($part, $quoted), $parts),
            'comma',
            true,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function toLowerCase(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'to-lower-case', $positional);

        $source = $positional[0];
        $quoted = $source instanceof SassString && $source->quoted;

        return new SassString(
            strtolower($this->requireStringArg($positional, 0, 'string.to-lower-case')),
            $quoted,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function toUpperCase(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'to-upper-case', $positional);

        $source = $positional[0];
        $quoted = $source instanceof SassString && $source->quoted;

        return new SassString(
            strtoupper($this->requireStringArg($positional, 0, 'string.to-upper-case')),
            $quoted,
        );
    }

    private function uniqueId(?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'unique-id');

        $this->uniqueId++;

        return new SassString('u' . $this->uniqueId);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function unquote(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'unquote', $positional);

        return new SassString($this->requireStringArg($positional, 0, 'string.unquote'));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function warnAboutDeprecatedStringFunction(
        ?BuiltinCallContext $context,
        string $name,
        array $positional = [],
    ): void {
        if (! ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)) {
            return;
        }

        $suggestions = $this->deprecatedStringSuggestion($name, $positional);

        $context?->warnAboutDeprecatedBuiltinFunction(
            $this->activeBuiltinContext->builtinDisplayName ?? 'string.' . $name,
            $suggestions,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deprecatedStringSuggestion(string $name, array $positional): string
    {
        $rawArguments = $this->activeBuiltinContext?->rawPositionalArguments();

        $arguments = $rawArguments === null
            ? $this->describeArguments($positional)
            : AstValueDescriber::describeArguments($rawArguments);

        return 'string.'
            . $name
            . '('
            . implode(', ', $arguments)
            . ')';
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
        if ($value instanceof SassString || $value instanceof SassNumber) {
            return (new ValueSerializer())->serialize($value);
        }

        if ($value instanceof SassList) {
            $items = $this->describeArguments($value->items);
            $glue  = $value->separator === 'comma' ? ', ' : ' ';
            $text  = implode($glue, $items);

            if ($value->bracketed) {
                return '[' . $text . ']';
            }

            return $text;
        }

        if ($value instanceof SassColor) {
            return (new ValueSerializer())->serialize($value);
        }

        return '';
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function requireStringArg(array $positional, int $index, string $context): string
    {
        $value = $positional[$index];

        if ($value instanceof SassString) {
            return $value->value;
        }

        if ($value instanceof SassNumber) {
            return (new ValueSerializer())->serialize($value);
        }

        throw new MissingFunctionArgumentsException(
            $this->builtinErrorContext($context),
            'a string argument',
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function requireIntegerArg(array $positional, int $index, string $context): int
    {
        $node = $positional[$index];

        if ($node instanceof SassNumber) {
            $value = $node->value;

            if (is_int($value)) {
                return $value;
            }

            if (! is_nan($value) && ! is_infinite($value) && floor($value) === $value) {
                return (int) $value;
            }
        }

        throw new MissingFunctionArgumentsException(
            $this->builtinErrorContext($context),
            'an integer argument',
        );
    }
}
