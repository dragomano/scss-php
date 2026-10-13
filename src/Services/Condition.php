<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser\Support\CssNamedColors;
use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\Values\Truthiness;
use Bugo\SCSS\Values\ValueFactory;
use Closure;

use function array_key_exists;
use function array_map;
use function count;
use function ctype_alpha;
use function ctype_xdigit;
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
        private ValueFactory $valueFactory,
        private Closure $cache,
        private ExpressionParserInterface $parser,
        private Text $text,
        private AstValueEvaluatorInterface $valueEvaluator,
        private ValueComparator $comparator,
    ) {}

    public function evaluate(string $condition, Environment $env, ?int $line = null): bool
    {
        $parsed = $this->parse($condition);

        return $this->evaluateParsed($parsed, $env, $line);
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
                ];

                $cache->parsed[$condition] = $node;

                return $node;
            }
        }

        if ($hasNot) {
            $node = [
                'type' => 'not',
                'item' => $this->parse(substr($condition, 4)),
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
            ]);
        }

        return $this->cacheAndReturn($condition, [
            'type' => 'value',
            'raw'  => $condition,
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
    private function evaluateParsed(array $condition, Environment $env, ?int $line = null): bool
    {
        $type = 'empty';

        if (isset($condition['type']) && is_string($condition['type'])) {
            $type = $condition['type'];
        }

        if ($type === 'empty') {
            return false;
        }

        if ($type === 'or') {
            $orItems = $this->text->extractStringKeyedArrayItems($condition['items'] ?? null);

            foreach ($orItems as $item) {
                if ($this->evaluateParsed($item, $env, $line)) {
                    return true;
                }
            }

            return false;
        }

        if ($type === 'and') {
            $andItems = $this->text->extractStringKeyedArrayItems($condition['items'] ?? null);

            foreach ($andItems as $item) {
                if (! $this->evaluateParsed($item, $env, $line)) {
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

            return ! $this->evaluateParsed($innerCondition, $env, $line);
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

            $left  = $this->resolveValue($leftRaw, $env, $line);
            $right = $this->resolveValue($rightRaw, $env, $line);

            return $this->comparator->compare($left, $operator, $right, $env);
        }

        $rawValue = '';

        if (isset($condition['raw']) && is_string($condition['raw'])) {
            $rawValue = $condition['raw'];
        }

        $value = $this->resolveValue($rawValue, $env, $line);

        return Truthiness::isTruthy($value);
    }

    private function resolveLiteralValue(string $value): AstNode
    {
        $cache = ($this->cache)();

        if (
            array_key_exists($value, $cache->literalValue)
            && $cache->literalValue[$value] instanceof AstNode
        ) {
            return $cache->literalValue[$value];
        }

        if ($value === 'true' || $value === 'false') {
            $literal = $this->valueFactory->createBooleanNode($value === 'true');

            $cache->literalValue[$value] = $literal;

            return $literal;
        }

        if ($value === 'null') {
            $literal = $this->valueFactory->createNullNode();

            $cache->literalValue[$value] = $literal;

            return $literal;
        }

        $numberLiteral = $this->parseNumberLiteral($value);

        if ($numberLiteral !== null) {
            [$numberRaw, $unit] = $numberLiteral;

            $number  = is_numeric($numberRaw) ? (float) $numberRaw : 0.0;
            $literal = new NumberNode($number, $unit !== '' ? $unit : null);

            $cache->literalValue[$value] = $literal;

            return $literal;
        }

        if ($this->isHexColorLiteral($value)) {
            $literal = new ColorNode($value);

            $cache->literalValue[$value] = $literal;

            return $literal;
        }

        if (StringHelper::isQuoted($value)) {
            $unquoted = StringHelper::unquote($value);
            $literal  = new StringNode($unquoted, true);

            $cache->literalValue[$value] = $literal;

            return $literal;
        }

        if (isset(CssNamedColors::NAMED_HEX[strtolower($value)])) {
            $literal = new ColorNode($value);

            $cache->literalValue[$value] = $literal;

            return $literal;
        }

        $literal = new StringNode($value);

        $cache->literalValue[$value] = $literal;

        return $literal;
    }

    private function resolveValue(string $raw, Environment $env, ?int $line = null): AstNode
    {
        $value = trim($raw);

        if ($value === '&') {
            return $this->valueEvaluator->evaluate(new StringNode('&'), $env);
        }

        if (str_starts_with($value, '$')) {
            return $this->valueEvaluator->evaluate(new VariableReferenceNode(substr($value, 1)), $env);
        }

        if (str_contains($value, '(') || str_contains($value, '&')) {
            $valueNode = $this->parser->parseInlineExpression($value);

            if ($line !== null && $valueNode instanceof FunctionNode) {
                $valueNode = $valueNode->withLine($line);
            }

            if (! ($valueNode instanceof StringNode && $valueNode->value === $value)) {
                return $this->valueEvaluator->evaluate($valueNode, $env);
            }
        }

        return $this->resolveLiteralValue($value);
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

            if ((in_array($char, ['=', '!', '<', '>'], true)) && $i + 1 < $length && $condition[$i + 1] === '=') {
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
                if (! ctype_alpha($unit[$i]) && $unit[$i] !== '%') {
                    return null;
                }
            }
        }

        return [$numberRaw, $unit];
    }

    private function isHexColorLiteral(string $value): bool
    {
        if (! str_starts_with($value, '#')) {
            return false;
        }

        $hex    = substr($value, 1);
        $length = strlen($hex);

        if (! in_array($length, [3, 4, 6, 8], true)) {
            return false;
        }

        return ctype_xdigit($hex);
    }
}
