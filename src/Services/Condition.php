<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\Truthiness;
use Closure;

use function array_key_exists;
use function array_map;
use function count;
use function ctype_alnum;
use function ctype_alpha;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

final readonly class Condition
{
    /** @param Closure(): ConditionCacheState $cache */
    public function __construct(
        private Closure $cache,
        private CompilerFrontend $parser,
        private Text $text,
        private AstValueEvaluatorInterface $valueEvaluator,
        private ValueComparator $comparator,
        private VariableResolver $variables,
        private ColorValueConverter $colors = new ColorValueConverter(),
    ) {}

    public function evaluate(
        string $condition,
        Environment $env,
        ?int $line = null,
        ?AstNode $origin = null,
    ): bool {
        $parsed = $this->parse($condition);

        return $this->evaluateParsed(
            $parsed,
            $env,
            $line,
            $this->parser->sourceFor($origin, $condition),
        );
    }

    /**
     * @return array<int, string>
     */
    public function splitTopLevelByOperator(string $condition, string $operator): array
    {
        $cache = ($this->cache)();
        $cacheKey = $operator . "\0" . $condition;

        if (array_key_exists($cacheKey, $cache->split)) {
            return $cache->split[$cacheKey];
        }

        $parts = $this->text->splitTopLevelByOperator($condition, $operator);

        $cache->split[$cacheKey] = $parts;

        return $parts;
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(string $condition): array
    {
        $cache = ($this->cache)();

        if (
            array_key_exists($condition, $cache->parsed)
            && is_array($cache->parsed[$condition])
        ) {
            /** @var array<string, mixed> $cached */
            $cached = $cache->parsed[$condition];

            return $cached;
        }

        $normalized = trim($condition);

        if ($normalized !== $condition && array_key_exists($normalized, $cache->parsed)) {
            $cache->parsed[$condition] = $cache->parsed[$normalized];

            if (is_array($cache->parsed[$condition])) {
                /** @var array<string, mixed> $cachedNormalized */
                $cachedNormalized = $cache->parsed[$condition];

                return $cachedNormalized;
            }
        }

        $condition = $normalized;

        if ($condition === '') {
            $node = ['type' => 'empty'];

            $cache->parsed[$condition] = $node;

            return $node;
        }

        if ($this->text->isWrappedBySingleOuterParentheses($condition)) {
            $node = $this->parse(substr($condition, 1, -1));

            $cache->parsed[$condition] = $node;

            return $node;
        }

        $hasOr  = str_contains($condition, ' or ');
        $hasAnd = str_contains($condition, ' and ');
        $hasNot = str_starts_with(strtolower($condition), 'not ');

        if (! $hasOr && ! $hasAnd && ! $hasNot) {
            return $this->parseLeaf($condition);
        }

        if ($hasOr) {
            $orParts = $this->splitTopLevelByOperator($condition, 'or');

            if (count($orParts) > 1) {
                $node = [
                    'type'  => 'or',
                    'items' => array_map($this->parse(...), $orParts),
                    'text'  => $condition,
                ];

                $cache->parsed[$condition] = $node;

                return $node;
            }
        }

        if ($hasAnd) {
            $andParts = $this->splitTopLevelByOperator($condition, 'and');

            if (count($andParts) > 1) {
                $node = [
                    'type'  => 'and',
                    'items' => array_map($this->parse(...), $andParts),
                    'text'  => $condition,
                ];

                $cache->parsed[$condition] = $node;

                return $node;
            }
        }

        if ($hasNot) {
            $node = [
                'type' => 'not',
                'item' => $this->parse(substr($condition, 4)),
                'text' => $condition,
            ];

            $cache->parsed[$condition] = $node;

            return $node;
        }

        return $this->parseLeaf($condition);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseLeaf(string $condition): array
    {
        $comparison = $this->splitComparison($condition);

        if ($comparison !== null) {
            [$leftRaw, $operator, $rightRaw] = $comparison;

            return $this->cacheAndReturn($condition, [
                'type'     => 'comparison',
                'left'     => $leftRaw,
                'operator' => $operator,
                'right'    => $rightRaw,
                'text'     => $condition,
            ]);
        }

        return $this->cacheAndReturn($condition, [
            'type' => 'value',
            'raw'  => $condition,
            'text' => $condition,
        ]);
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private function cacheAndReturn(string $condition, array $node): array
    {
        ($this->cache)()->parsed[$condition] = $node;

        return $node;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function evaluateParsed(
        array $condition,
        Environment $env,
        ?int $line,
        ?SourceSpan $source,
    ): bool {
        $type = 'empty';
        if (isset($condition['text']) && is_string($condition['text'])) {
            $source = $this->parser->locate($condition['text'], $source);
        }

        if (isset($condition['type']) && is_string($condition['type'])) {
            $type = $condition['type'];
        }

        if ($type === 'empty') {
            return false;
        }

        if ($type === 'or') {
            $orItems = $this->text->extractStringKeyedArrayItems($condition['items'] ?? null);

            $offset = 0;

            foreach ($orItems as $item) {
                if ($this->evaluateParsed(
                    $item,
                    $env,
                    $line,
                    $this->nextConditionSource(
                        $item,
                        $source,
                        $offset,
                    ),
                )) {
                    return true;
                }
            }

            return false;
        }

        if ($type === 'and') {
            $andItems = $this->text->extractStringKeyedArrayItems($condition['items'] ?? null);

            $offset = 0;

            foreach ($andItems as $item) {
                if (! $this->evaluateParsed(
                    $item,
                    $env,
                    $line,
                    $this->nextConditionSource(
                        $item,
                        $source,
                        $offset,
                    ),
                )) {
                    return false;
                }
            }

            return true;
        }

        if ($type === 'not') {
            $innerCondition = ['type' => 'empty'];

            if (isset($condition['item']) && is_array($condition['item'])) {
                /** @var array<string, mixed> $innerCondition */
                $innerCondition = $condition['item'];
            }

            return ! $this->evaluateParsed(
                $innerCondition,
                $env,
                $line,
                $source?->slice(4),
            );
        }

        if ($type === 'comparison') {
            $leftRaw  = '';
            $rightRaw = '';
            $operator = '==';

            if (isset($condition['left']) && is_string($condition['left'])) {
                $leftRaw = $condition['left'];
            }

            if (isset($condition['right']) && is_string($condition['right'])) {
                $rightRaw = $condition['right'];
            }

            if (isset($condition['operator']) && is_string($condition['operator'])) {
                $operator = $condition['operator'];
            }

            $left  = $this->resolveValue($leftRaw, $env, $line, $source);
            $right = $this->resolveValue(
                $rightRaw,
                $env,
                $line,
                $source?->slice(strlen($leftRaw)),
            );

            return $this->comparator->compare($left, $operator, $right);
        }

        $rawValue = '';

        if (isset($condition['raw']) && is_string($condition['raw'])) {
            $rawValue = $condition['raw'];
        }

        $value = $this->resolveValue($rawValue, $env, $line, $source);

        return Truthiness::isTruthy($value);
    }

    /** @param array<string, mixed> $condition */
    private function nextConditionSource(
        array $condition,
        ?SourceSpan $source,
        int &$offset,
    ): ?SourceSpan {
        return isset($condition['text']) && is_string($condition['text'])
            ? $this->parser->nextSpan($condition['text'], $source, $offset)
            : $source;
    }

    private function resolveLiteralValue(string $value): SassValue
    {
        $cache = ($this->cache)();

        return $cache->literalValue[$value] ??= $this->parseLiteralValue($value);
    }

    private function parseLiteralValue(string $value): SassValue
    {
        if ($value === 'true' || $value === 'false') {
            return SassBoolean::fromBool($value === 'true');
        }

        if ($value === 'null') {
            return SassNull::instance();
        }

        $numberLiteral = $this->parseNumberLiteral($value);

        if ($numberLiteral !== null) {
            [$numberRaw, $unit] = $numberLiteral;

            $number = is_numeric($numberRaw) ? (float) $numberRaw : 0.0;

            return new SassNumber($number, $unit !== '' ? $unit : null);
        }

        if (StringHelper::isQuoted($value)) {
            return new SassString(StringHelper::unquote($value), true);
        }

        return $this->colors->fromLiteral($value) ?? new SassString($value);
    }

    private function resolveValue(
        string $raw,
        Environment $env,
        ?int $line,
        ?SourceSpan $source,
    ): SassValue {
        $value = trim($raw);

        if ($value === '&') {
            return ParentSelectorValue::fromSelector(
                $env->getCurrentScope()->ruleExecutionState()->parentSelector(),
            );
        }

        $startsWithVariable = str_starts_with($value, '$');
        if ($startsWithVariable && $this->isBareVariableReference($value)) {
            return $this->variables->resolve(substr($value, 1), $env);
        }

        if ($startsWithVariable || str_contains($value, '(') || str_contains($value, '&')) {
            $valueNode = $this->parser->parseIn($value, $source);

            if ($source === null && $line !== null && $valueNode instanceof FunctionNode) {
                $valueNode = $valueNode->withLine($line);
            }

            if (! ($valueNode instanceof StringNode && $valueNode->value === $value)) {
                return $this->valueEvaluator->evaluate($valueNode, $env);
            }
        }

        return $this->resolveLiteralValue($value);
    }

    private function isBareVariableReference(string $value): bool
    {
        $length = strlen($value);

        for ($i = 1; $i < $length; $i++) {
            $char = $value[$i];

            if ($char < "\x80" && ! ctype_alnum($char) && $char !== '-' && $char !== '_') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function splitComparison(string $condition): ?array
    {
        $cache = ($this->cache)();

        if (array_key_exists($condition, $cache->comparison)) {
            return $cache->comparison[$condition];
        }

        $length = strlen($condition);

        for ($i = 0; $i < $length; $i++) {
            $char           = $condition[$i];
            $operator       = null;
            $operatorLength = 0;

            if ((in_array(
                $char,
                ['=', '!', '<', '>'],
                true,
            )) && $i + 1 < $length && $condition[$i + 1] === '=') {
                $operator       = $char . '=';
                $operatorLength = 2;
            } elseif ($char === '<' || $char === '>') {
                $operator       = $char;
                $operatorLength = 1;
            }

            if ($operator === null) {
                continue;
            }

            $left  = trim(substr($condition, 0, $i));
            $right = trim(substr($condition, $i + $operatorLength));

            if ($left === '' || $right === '') {
                continue;
            }

            $comparison = [$left, $operator, $right];

            $cache->comparison[$condition] = $comparison;

            return $comparison;
        }

        $cache->comparison[$condition] = null;

        return null;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function parseNumberLiteral(string $value): ?array
    {
        $parts = StringHelper::parseNumberPrefix($value);

        if ($parts === null) {
            return null;
        }

        [$numberRaw, $unit] = $parts;

        if ($unit !== '') {
            $unitLength = strlen($unit);

            for ($i = 0; $i < $unitLength; $i++) {
                if ($unit[$i] >= "\x80" || (! ctype_alpha($unit[$i]) && $unit[$i] !== '%')) {
                    return null;
                }
            }
        }

        return [$numberRaw, $unit];
    }
}
