<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\BoolConditionResult;
use Bugo\SCSS\Services\Evaluation\CssConditionResult;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\Truthiness;
use Throwable;

use function array_filter;
use function array_map;
use function array_push;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function in_array;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

final readonly class ConditionalEvaluator
{
    public function __construct(
        private Condition $condition,
        private ValueComparator $comparator,
        private Text $text,
        private Interpolation $interpolation,
        private SlashDivisionEvaluator $valueEvaluator,
        private AstValueFormatterInterface $valueFormatter,
        private ComparisonListEvaluatorInterface $comparisonListEvaluator,
        private ValueSerializerInterface $serializer,
        private StringConcatenationEvaluator $concatenation,
    ) {}

    /**
     * @param array<int, AstNode> $arguments
     */
    public function evaluateInlineIfFunction(
        string $name,
        array $arguments,
        Environment $env,
        bool $allowCssConditions = true,
    ): ?SassValue {
        if ($arguments === []) {
            return null;
        }

        return $this->evaluateInlineIfFunctionInner($arguments, $env, $allowCssConditions);
    }

    /**
     * @param list<SassValue> $arguments
     */
    public function evaluateSpecialUrlFunction(
        string $name,
        array $arguments,
        Environment $env,
    ): ?SassValue {
        if (count($arguments) !== 1) {
            return null;
        }

        $argument = $arguments[0];

        if ($argument instanceof SassString) {
            $value = $this->interpolation->replaceInterpolations(
                $argument->value,
                $env,
                $argument->quoted,
            );

            if ($argument->quoted) {
                return new SassCssFunction('url', [new SassString($value, true)]);
            }

            $value = $this->text->replaceVariableReferencesInText($value, $env);
        } else {
            $value = $this->serializer->serialize($argument);
            $value = $this->interpolation->replaceInterpolations($value, $env);
            $value = $this->text->replaceVariableReferencesInText($value, $env);
            $value = $this->collapseUrlStringConcatenation($value);
        }

        return new SassCssFunction('url', [
            StringHelper::isQuoted($value)
                ? new SassString(StringHelper::unquote($value), true)
                : new SassString($value),
        ]);
    }

    public function evaluateLogicalList(ListNode $list, Environment $env): ?SassValue
    {
        if ($list->separator !== 'space' || ! $this->hasLogicalOperator($list->items)) {
            return null;
        }

        return $this->evaluateLogicalItems(array_values($list->items), $env);
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    private function evaluateInlineIfFunctionInner(
        array $arguments,
        Environment $env,
        bool $allowCssConditions,
    ): SassValue {
        $decoded  = $this->decodeIfArguments($arguments, $env);
        $clauses  = $decoded['clauses'];
        $else     = $decoded['else'];
        $cssParts = [];
        $isCss    = false;

        foreach ($clauses as [$condition, $value]) {
            $result = $this->evaluateInlineIfCondition($condition, $env, ! $allowCssConditions);

            if ($result instanceof BoolConditionResult) {
                if ($result->value) {
                    return $this->resolveOperand($value, $env);
                }

                continue;
            }

            $isCss      = true;
            $valueText  = $this->serializer->serialize($this->resolveOperand($value, $env));
            $cssParts[] = $result->expression . ': ' . $valueText;
        }

        if ($isCss) {
            $expression = 'if(' . implode('; ', $cssParts);

            if ($else !== null) {
                $expression .= '; else: '
                    . $this->serializer->serialize($this->resolveOperand($else, $env));
            }

            $expression .= ')';

            return new SassString($expression);
        }

        return $else !== null
            ? $this->resolveOperand($else, $env)
            : SassNull::instance();
    }

    /**
     * @param array<int, AstNode> $arguments
     * @return array{clauses: list<array{AstNode|SassValue, AstNode|SassValue}>, else: AstNode|SassValue|null}
     */
    private function decodeIfArguments(array $arguments, Environment $env): array
    {
        $expanded = [];
        $named    = [];

        foreach ($arguments as $argument) {
            if ($argument instanceof SpreadArgumentNode) {
                $value = $this->valueEvaluator->evaluate($argument->value, $env);

                if ($value instanceof SassList) {
                    array_push(
                        $expanded,
                        ...array_map(
                            $this->valueEvaluator->applySlashArithmetic(...),
                            $value->items,
                        ),
                    );

                    if ($value instanceof SassArgumentList) {
                        $env->keywordAccess->markAccessed($value);

                        foreach ($value->keywords as $name => $item) {
                            $named[NameNormalizer::normalize((string) $name)] = $item;
                        }
                    }
                } else {
                    $expanded[] = $value;
                }

                continue;
            }

            if ($argument instanceof NamedArgumentNode) {
                $named[NameNormalizer::normalize($argument->name)] = $argument->value;
            }

            $expanded[] = $argument;
        }

        $arguments = $expanded;

        $positional = array_values(array_filter(
            $arguments,
            static fn(AstNode|SassValue $argument): bool => ! $argument instanceof NamedArgumentNode,
        ));

        if ($named !== []) {
            $condition          = $named['condition'] ?? $positional[0] ?? null;
            $conditionFromNamed = isset($named['condition']);

            $remaining = $conditionFromNamed ? $positional : array_slice($positional, 1);
            $ifTrue    = $named['if-true'] ?? $remaining[0] ?? null;
            $ifFalse   = $named['if-false'] ?? $remaining[1] ?? null;

            if ($condition !== null && $ifTrue !== null) {
                return [
                    'clauses' => [[$condition, $ifTrue]],
                    'else'    => $ifFalse,
                ];
            }
        }

        $hasSentinel = false;

        foreach ($arguments as $argument) {
            if (
                ($argument instanceof StringNode
                    || $argument instanceof SassString)
                && $argument->value === '__else__'
            ) {
                $hasSentinel = true;

                break;
            }
        }

        if (! $hasSentinel && count($arguments) === 3) {
            return [
                'clauses' => [[$arguments[0], $arguments[1]]],
                'else'    => $arguments[2],
            ];
        }

        $clauses = [];
        $else    = null;
        $count   = count($arguments);
        $index   = 0;

        while ($index < $count) {
            $argument = $arguments[$index];

            if (
                ($argument instanceof StringNode
                    || $argument instanceof SassString)
                && $argument->value === '__else__'
            ) {
                $else ??= $arguments[$index + 1] ?? null;
                $index += 2;

                continue;
            }

            $clauses[] = [$argument, $arguments[$index + 1] ?? SassNull::instance()];
            $index    += 2;
        }

        return ['clauses' => $clauses, 'else' => $else];
    }

    private function evaluateInlineIfCondition(
        AstNode|SassValue $condition,
        Environment $env,
        bool $forceBoolean = false,
    ): BoolConditionResult|CssConditionResult {
        if ($condition instanceof SassValue) {
            return $this->evaluateConditionValue($condition, $env, $forceBoolean);
        }

        $condition = $this->normalizeRawConnectorIfs($condition, $env);

        $isParenthesized = ($condition instanceof ListNode || $condition instanceof FunctionNode) && $condition->parenthesized;

        if (
            $condition instanceof ListNode
            && $condition->separator === 'space'
            && count($condition->items) > 0
            && $this->hasLogicalOperator($condition->items)
        ) {
            $result = $this->evaluateInlineIfListCondition(
                array_values($condition->items),
                $env,
                $forceBoolean,
            );

            if ($result instanceof CssConditionResult) {
                $result = new CssConditionResult($this->wrapParensIfNeeded(
                    $isParenthesized,
                    $result->expression,
                ), );
            }

            return $result;
        }

        if (
            $condition instanceof FunctionNode
            && strtolower($condition->name) === 'sass'
            && $condition->arguments !== []
        ) {
            return $this->evaluateInlineIfCondition($condition->arguments[0], $env, true);
        }

        $value = $this->valueEvaluator->evaluate($condition, $env);

        return $this->evaluateConditionValue(
            $value,
            $env,
            $forceBoolean,
            $isParenthesized,
            $condition,
        );
    }

    private function evaluateConditionValue(
        SassValue $value,
        Environment $env,
        bool $forceBoolean,
        bool $isParenthesized = false,
        ?AstNode $origin = null,
    ): BoolConditionResult|CssConditionResult {
        if (
            $value instanceof SassCssFunction
            && strtolower($value->name) === 'sass'
            && $value->arguments !== []
        ) {
            return $this->evaluateConditionValue($value->arguments[0], $env, true);
        }

        if (
            $value instanceof SassList
            && $value->separator === 'space'
            && ! $value->isEmpty()
        ) {
            return $this->evaluateInlineIfListCondition($value->items, $env, $forceBoolean);
        }

        if ($value instanceof SassString && ! $forceBoolean && ! $value->quoted) {
            $expression = trim($value->value);

            if ($this->isLikelySassBooleanCondition($expression)) {
                return new BoolConditionResult($this->condition->evaluate(
                    $expression,
                    $env,
                    origin: $origin,
                ));
            }

            return new CssConditionResult($this->wrapParensIfNeeded(
                $isParenthesized,
                $value->value,
            ), );
        }

        if ($value instanceof SassCssFunction && ! $forceBoolean) {
            return new CssConditionResult($this->wrapParensIfNeeded(
                $isParenthesized,
                $this->serializer->serialize($value),
            ), );
        }

        return new BoolConditionResult(Truthiness::isTruthy($value));
    }

    private function resolveOperand(AstNode|SassValue $item, Environment $env): SassValue
    {
        return $item instanceof SassValue
            ? $item
            : $this->valueEvaluator->evaluate($item, $env);
    }

    private function wrapParensIfNeeded(bool $isParenthesized, string $expression): string
    {
        if (! $isParenthesized) {
            return $expression;
        }

        return '(' . trim($expression) . ')';
    }

    private function stripRedundantRawParens(string $expression): string
    {
        $expression = trim($expression);

        if (
            $expression === ''
            || $expression[0] !== '('
            || $expression[strlen($expression) - 1] !== ')'
        ) {
            return $expression;
        }

        $depth = 0;

        for ($i = 0; $i < strlen($expression); $i++) {
            if ($expression[$i] === '(') {
                $depth++;
            } elseif ($expression[$i] === ')') {
                $depth--;

                if ($depth === 0 && $i !== strlen($expression) - 1) {
                    return $expression;
                }
            }
        }

        return substr($expression, 1, -1);
    }

    private function normalizeRawConnectorIfs(AstNode $node, Environment $env): AstNode
    {
        if ($node instanceof FunctionNode && strtolower($node->name) === 'if') {
            $decoded = $this->decodeIfArguments($node->arguments, $env);

            if (count($decoded['clauses']) === 0 && $decoded['else'] !== null) {
                return new StringNode(
                    'if(else: '
                    . $this->serializer->serialize(
                        $this->resolveOperand($decoded['else'], $env),
                    )
                    . ')',
                );
            }

            return new FunctionNode(
                $node->name,
                array_map(
                    fn(AstNode $argument): AstNode => $this->normalizeRawConnectorIfs(
                        $argument,
                        $env,
                    ),
                    $node->arguments,
                ),
            );
        }

        if ($node instanceof ListNode) {
            $items = array_map(
                fn(AstNode $item): AstNode => $this->normalizeRawConnectorIfs($item, $env),
                $node->items,
            );

            $items = $this->mergeInterpolatedFunctionCalls($items);

            return new ListNode(
                array_values($items),
                $node->separator,
                $node->bracketed,
                $node->parenthesized,
            );
        }

        if ($node instanceof StringNode && str_contains($node->value, '#{')) {
            try {
                $value = $this->interpolation->replaceInterpolations(
                    $node->value,
                    $env,
                    $node->quoted,
                    $node,
                );
            } catch (Throwable) {
                $value = $node->value;
            }

            return new StringNode($value, $node->quoted);
        }

        return $node;
    }

    /**
     * An interpolation like `#{css}()` is parsed as a bare string followed by an
     * empty parenthesized group; merge them into a single function call.
     *
     * @param AstNode[] $items
     * @return AstNode[]
     */
    private function mergeInterpolatedFunctionCalls(array $items): array
    {
        $merged = [];

        foreach ($items as $item) {
            $previous = $merged === [] ? null : $merged[count($merged) - 1];

            if (
                $previous instanceof StringNode
                && ! $previous->quoted
                && (
                    ($item instanceof ListNode && $item->parenthesized && count(
                        $item->items,
                    ) === 0)
                    || ($item instanceof MapNode && count($item->pairs) === 0)
                )
            ) {
                $merged[count($merged) - 1] = new FunctionNode($previous->value, []);

                continue;
            }

            $merged[] = $item;
        }

        return $merged;
    }

    /**
     * @param array<int, AstNode|SassValue> $items
     */
    private function hasLogicalOperator(array $items): bool
    {
        foreach ($items as $item) {
            if (
                $item instanceof StringNode
                && ! $item->quoted
                && in_array(
                    strtolower(trim($item->value)),
                    ['and', 'or', 'not'],
                    true,
                )
            ) {
                return true;
            }

            if (
                $item instanceof FunctionNode
                && in_array(
                    strtolower($item->name),
                    ['and', 'or', 'not'],
                    true,
                )
                && count($item->arguments) >= 1
            ) {
                return true;
            }
        }

        return false;
    }

    private function isLikelySassBooleanCondition(string $expression): bool
    {
        $trimmed = trim($expression);

        if ($trimmed === '') {
            return false;
        }

        if (str_starts_with($trimmed, '$')) {
            return true;
        }

        if (str_starts_with(strtolower($trimmed), 'not ')) {
            return true;
        }

        return str_contains($trimmed, '==')
            || str_contains($trimmed, '!=')
            || str_contains($trimmed, '>=')
            || str_contains($trimmed, '<=')
            || str_contains($trimmed, ' > ')
            || str_contains($trimmed, ' < ');
    }

    private function collapseUrlStringConcatenation(string $value): string
    {
        $parts       = [];
        $current     = '';
        $quote       = null;
        $length      = strlen($value);
        $hasOperator = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($quote !== null) {
                $current .= $char;

                if ($char === '\\' && $i + 1 < $length) {
                    $i++;

                    $current .= $value[$i];

                    continue;
                }

                if ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote    = $char;
                $current .= $char;

                continue;
            }

            if ($char === '+') {
                $parts[]     = trim($current);
                $current     = '';
                $hasOperator = true;

                continue;
            }

            $current .= $char;
        }

        $parts[] = trim($current);

        if (! $hasOperator) {
            return trim($value);
        }

        $combined = '';
        $quoted   = false;

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (StringHelper::isQuoted($part)) {
                $combined .= StringHelper::unquote($part);
                $quoted    = true;

                continue;
            }

            $combined .= $part;
        }

        if ($combined === '') {
            return trim($value);
        }

        return $quoted ? '"' . $combined . '"' : $combined;
    }

    /**
     * @param list<AstNode|SassValue> $items
     */
    private function evaluateInlineIfListCondition(
        array $items,
        Environment $env,
        bool $forceBoolean,
    ): BoolConditionResult|CssConditionResult {
        $items   = $this->normalizeLogicalOperatorFunctions($items);
        $orParts = $this->splitByOperator($items, 'or');

        if (count($orParts) > 1) {
            $cssParts = [];

            foreach ($orParts as $part) {
                $partResult = $this->evaluateInlineIfListCondition($part, $env, $forceBoolean);

                if ($partResult instanceof BoolConditionResult) {
                    if ($partResult->value) {
                        return new BoolConditionResult(true);
                    }

                    continue;
                }

                $cssParts[] = $partResult->expression;
            }

            if ($cssParts === []) {
                return new BoolConditionResult(false);
            }

            if (count($cssParts) === 1) {
                $cssParts[0] = $this->stripRedundantRawParens($cssParts[0]);
            }

            return new CssConditionResult(implode(' or ', $cssParts));
        }

        $andParts = $this->splitByOperator($items, 'and');

        if (count($andParts) > 1) {
            $cssParts = [];

            foreach ($andParts as $part) {
                $partResult = $this->evaluateInlineIfListCondition($part, $env, $forceBoolean);

                if ($partResult instanceof BoolConditionResult) {
                    if (! $partResult->value) {
                        return new BoolConditionResult(false);
                    }

                    continue;
                }

                $cssParts[] = $partResult->expression;
            }

            if ($cssParts === []) {
                return new BoolConditionResult(true);
            }

            if (count($cssParts) === 1) {
                $cssParts[0] = $this->stripRedundantRawParens($cssParts[0]);
            }

            return new CssConditionResult(implode(' and ', $cssParts));
        }

        $first = $items[0] ?? null;

        if (
            ($first instanceof StringNode
                || $first instanceof SassString)
            && ! $first->quoted
            && strtolower(trim($first->value)) === 'not'
        ) {
            $rest = array_slice($items, 1);

            if ($rest === []) {
                return new BoolConditionResult(false);
            }

            $restResult = count($rest) > 1
                ? $this->evaluateInlineIfListCondition($rest, $env, $forceBoolean)
                : $this->evaluateInlineIfCondition($rest[0], $env, $forceBoolean);

            if ($restResult instanceof BoolConditionResult) {
                return new BoolConditionResult(! $restResult->value);
            }

            $expr = $restResult->expression;

            if (str_contains($expr, ' and ') || str_contains($expr, ' or ')) {
                $expr = '(' . $expr . ')';
            }

            return new CssConditionResult('not ' . $expr);
        }

        $comparisonResult = $this->evaluateInlineIfListComparison($items, $env);

        if ($comparisonResult !== null) {
            return new BoolConditionResult($comparisonResult);
        }

        if (count($items) === 1) {
            return $this->evaluateInlineIfCondition($items[0], $env, $forceBoolean);
        }

        if ($forceBoolean) {
            return new BoolConditionResult(true);
        }

        return new CssConditionResult(implode(' ', array_map(
            fn(AstNode|SassValue $item): string => $item instanceof SassValue
                    ? $this->serializer->serialize($item)
                    : $this->valueFormatter->format($item, $env),
            $items,
        )), );
    }

    /**
     * @param list<AstNode|SassValue> $items
     * @return list<list<AstNode|SassValue>>
     */
    private function splitByOperator(array $items, string $operator): array
    {
        $parts   = [];
        $current = [];

        foreach ($items as $item) {
            if (
                ($item instanceof StringNode
                    || $item instanceof SassString)
                && ! $item->quoted
                && strtolower(trim($item->value)) === $operator
            ) {
                if ($current !== []) {
                    $parts[] = $current;
                }

                $current = [];

                continue;
            }

            $current[] = $item;
        }

        if ($current !== []) {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * @param list<AstNode|SassValue> $items
     */
    private function evaluateInlineIfListComparison(array $items, Environment $env): ?bool
    {
        if (
            count($items) !== 3
            || ! (
                $items[1] instanceof StringNode
                || $items[1] instanceof SassString
            )
        ) {
            return null;
        }

        $operator = trim($items[1]->value);

        if (! in_array(
            $operator,
            ['==', '!=', '>=', '<=', '>', '<'],
            true,
        )) {
            return null;
        }

        return $this->comparator->compare(
            $this->resolveOperand($items[0], $env),
            $operator,
            $this->resolveOperand($items[2], $env),
        );
    }

    /**
     * @param list<AstNode|SassValue> $items
     */
    private function evaluateLogicalItems(array $items, Environment $env): ?SassValue
    {
        $items   = $this->normalizeLogicalOperatorFunctions($items);
        $orParts = $this->splitByOperator($items, 'or');

        if (count($orParts) > 1) {
            $last = null;

            foreach ($orParts as $part) {
                $result = $this->evaluateLogicalItems($part, $env);

                if ($result === null) {
                    return null;
                }

                if (Truthiness::isTruthy($result)) {
                    return $result;
                }

                $last = $result;
            }

            return $last;
        }

        $andParts = $this->splitByOperator($items, 'and');

        if (count($andParts) > 1) {
            $last = null;

            foreach ($andParts as $part) {
                $result = $this->evaluateLogicalItems($part, $env);

                if ($result === null) {
                    return null;
                }

                if (! Truthiness::isTruthy($result)) {
                    return $result;
                }

                $last = $result;
            }

            return $last;
        }

        $first = $items[0] ?? null;

        if (
            ($first instanceof StringNode
                || $first instanceof SassString)
            && ! $first->quoted
            && strtolower(trim($first->value)) === 'not'
        ) {
            $rest = array_slice($items, 1);

            if ($rest === []) {
                return SassBoolean::fromBool(false);
            }

            $operand  = $this->evaluateSingleLogicalOperand(
                $rest[0],
                $env,
                count($rest) === 1,
            );
            $inverted = SassBoolean::fromBool(! Truthiness::isTruthy($operand));

            if (count($rest) === 1) {
                return $inverted;
            }

            return $this->evaluateLogicalItems([$inverted, ...array_slice($rest, 1)], $env);
        }

        if (count($items) === 1) {
            $item = $items[0];

            if (
                $item instanceof FunctionNode
                && strtolower($item->name) === 'sass'
                && count($item->arguments) >= 1
            ) {
                return $this->valueEvaluator->evaluate($item->arguments[0], $env);
            }

            $evaluated = $this->resolveOperand($item, $env);

            if (
                $evaluated instanceof SassList
                && $evaluated->parenthesized
                && count($evaluated->items) === 1
            ) {
                return $evaluated->items[0];
            }

            return $evaluated;
        }

        if ($this->hasLogicalOperator($items)) {
            return null;
        }

        $syntax = array_values(array_filter(
            $items,
            static fn(AstNode|SassValue $item): bool => $item instanceof AstNode,
        ), );

        if (count($syntax) === count($items)) {
            return $this->valueEvaluator->evaluate(new ListNode($syntax, 'space'), $env);
        }

        $values = array_map(
            fn(AstNode|SassValue $item): SassValue => $this->resolveOperand($item, $env),
            $items,
        );

        $list = new SassList($values);

        return $this->comparisonListEvaluator->evaluate($list, $env)
            ?? $this->concatenation->evaluate($list, $env)
            ?? $list;
    }

    private function evaluateSingleLogicalOperand(
        AstNode|SassValue $item,
        Environment $env,
        bool $evaluateFully,
    ): SassValue {
        if ($evaluateFully) {
            return $this->resolveOperand($item, $env);
        }

        if (
            $item instanceof FunctionNode
            && strtolower($item->name) === 'sass'
            && count($item->arguments) >= 1
        ) {
            return $this->valueEvaluator->evaluate($item->arguments[0], $env);
        }

        return match (true) {
            $item instanceof SassValue => $item,
            $item instanceof BooleanNode => SassBoolean::fromBool($item->value),
            $item instanceof NullNode => SassNull::instance(),
            default => SassBoolean::fromBool(true),
        };
    }

    /**
     * @param list<AstNode|SassValue> $items
     * @return list<AstNode|SassValue>
     */
    private function normalizeLogicalOperatorFunctions(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! $item instanceof FunctionNode || count($item->arguments) !== 1) {
                $normalized[] = $item;

                continue;
            }

            $name = strtolower($item->name);

            if (! in_array(
                $name,
                ['and', 'or', 'not'],
                true,
            )) {
                $normalized[] = $item;

                continue;
            }

            $normalized[] = new StringNode($name);
            $normalized[] = $item->arguments[0];
        }

        return $normalized;
    }
}
