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
use Override;

use function array_map;
use function floor;
use function implode;
use function is_infinite;
use function is_int;
use function is_nan;

final class SassStringModule extends AbstractModule
{
    private int $uniqueId = 0;

    #[Override]
    public function getName(): string
    {
        return 'string';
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
            $function = BuiltinFunctionCatalog::for(self::class)->definitions[$name] ?? null;

            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $function['function']->parameters ?? null,
            )->validatedPositional();

            if ($function === null) {
                throw new UnknownSassFunctionException('string', $name);
            }

            /** @var SassValue $result */
            $result = $this->{$function['method']}($positional, $context);

            return $result;
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction(
        'insert',
        ['string' => true, 'insert' => true, 'index' => true],
        'str-insert',
    )]
    private function insert(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'insert', $positional);

        $string = $this->requireStringArg($positional, 0, 'string.insert');
        $insert = $this->requireStringArg($positional, 1, 'string.insert');
        $index  = $this->requireIntegerArg($positional, 2, 'string.insert');

        return $string->insert($insert, $index);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('index', ['string' => true, 'substring' => true], 'str-index')]
    private function index(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'index', $positional);

        $string    = $this->requireStringArg($positional, 0, 'string.index');
        $substring = $this->requireStringArg($positional, 1, 'string.index');
        $index     = $string->indexOf($substring);

        return $index === null ? SassNull::instance() : new SassNumber($index);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('length', ['string' => true], 'str-length')]
    private function length(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'length', $positional);

        $value = $this->requireStringArg($positional, 0, 'string.length');

        return new SassNumber($value->length());
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('quote', ['string' => true], 'quote')]
    private function quote(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'quote', $positional);

        return new SassString(
            $this->requireStringArg(
                $positional,
                0,
                'string.quote',
            )->value,
            true,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction(
        'slice',
        ['string' => true, 'start-at' => true, 'end-at' => false],
        'str-slice',
    )]
    private function slice(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'slice', $positional);

        $string = $this->requireStringArg($positional, 0, 'string.slice');
        $start  = $this->requireIntegerArg($positional, 1, 'string.slice');

        $end = isset($positional[2])
            ? $this->requireIntegerArg($positional, 2, 'string.slice')
            : -1;

        return $string->slice($start, $end);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('split', ['string' => true, 'separator' => true, 'limit' => false])]
    private function split(
        array $positional,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedStringFunction($context, 'split', $positional);

        $string    = $this->requireStringArg($positional, 0, 'string.split');
        $separator = $this->requireStringArg($positional, 1, 'string.split');
        $limitNode = $positional[2] ?? null;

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

        return $string->split(
            $separator,
            $limit,
            $this->builtinCallReference('string.split'),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('to-lower-case', ['string' => true], 'to-lower-case')]
    private function toLowerCase(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'to-lower-case', $positional);

        return $this->requireStringArg($positional, 0, 'string.to-lower-case')->toLowerCase();
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('to-upper-case', ['string' => true], 'to-upper-case')]
    private function toUpperCase(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'to-upper-case', $positional);

        return $this->requireStringArg($positional, 0, 'string.to-upper-case')->toUpperCase();
    }

    /** @param array<int, SassValue> $positional */
    #[BuiltinFunction('unique-id', [], 'unique-id')]
    private function uniqueId(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'unique-id', $positional);

        $this->uniqueId++;

        return new SassString('u' . $this->uniqueId);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    #[BuiltinFunction('unquote', ['string' => true], 'unquote')]
    private function unquote(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $this->warnAboutDeprecatedStringFunction($context, 'unquote', $positional);

        return new SassString($this->requireStringArg($positional, 0, 'string.unquote')->value);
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
    private function requireStringArg(
        array $positional,
        int $index,
        string $context,
    ): SassString {
        $value = $positional[$index];

        if ($value instanceof SassString) {
            return $value;
        }

        if ($value instanceof SassNumber) {
            return new SassString((new ValueSerializer())->serialize($value));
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
