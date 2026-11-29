<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;
use Bugo\SCSS\Utils\MediaQuery;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

use function count;
use function ctype_alpha;
use function ctype_digit;
use function ctype_space;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function max;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strspn;
use function strtolower;
use function substr;
use function trim;

final readonly class Text
{
    public function __construct(
        private CompilerFrontend $parser,
        private AstValueEvaluatorInterface $valueEvaluator,
        private ValueSerializerInterface $valueSerializer,
        private Interpolation $interpolation,
        private Style $style,
        private VariableResolver $variables,
    ) {}

    private function formatValue(SassValue $value): string
    {
        return $value instanceof SassNull
            ? ''
            : $this->valueSerializer->serialize($value, $this->style);
    }

    public function resolveSupportsCondition(
        string $condition,
        Environment $env,
        ?AstNode $origin = null,
    ): string {
        $resolved = $this->unwrapRedundantSupportsParentheses($condition);
        $resolved = $this->interpolation->interpolateText($resolved, $env, $origin);
        $resolved = $this->normalizeCssLogicalOperators($resolved);

        $resolved = $this->normalizeSupportsFeatureDeclarations(
            $resolved,
            $env,
            $this->parser->sourceFor($origin, $resolved),
        );

        $resolved = trim($resolved);

        if (
            ! $this->hasTopLevelLogicalOperator($resolved)
            && ! str_contains(strtolower($resolved), 'not')
        ) {
            return $resolved;
        }

        $parsed = $this->parseSupportsExpression($resolved);

        return trim($this->renderSupportsExpression($parsed, true));
    }

    public function resolveDirectivePrelude(
        string $prelude,
        Environment $env,
        ?AstNode $origin = null,
    ): string {
        $prelude  = $this->normalizeCssLogicalOperators($prelude);
        $prelude  = $this->collapseNegatedGeneralQueries($prelude);

        $resolved = str_contains($prelude, '#{')
            ? $this->interpolation->interpolateText($prelude, $env, $origin)
            : $prelude;

        $resolved = $this->replaceVariableReferencesInText($resolved, $env);

        return CssCommentRemover::stripPrelude($resolved);
    }

    public function normalizeMediaQueryPrelude(string $prelude): string
    {
        $prelude = $this->unwrapRedundantNotParentheses($prelude);
        $padded  = $this->padMediaQueryOperators($prelude);
        $queries = MediaQuery::parseList($padded);

        if ($queries === null) {
            $stripped = CssCommentRemover::stripAll($padded);

            if ($stripped !== '') {
                $queries = MediaQuery::parseList($stripped);
            }

            return $queries === null ? $padded : MediaQuery::serializeList($queries);
        }

        return MediaQuery::serializeList($queries);
    }

    public function evaluateMediaFeatureOperands(
        string $prelude,
        Environment $env,
        ?AstNode $origin = null,
    ): string {
        $source = $this->parser->sourceFor($origin, $prelude);
        $length = strlen($prelude);
        $result = '';
        $index  = 0;

        while ($index < $length) {
            if ($prelude[$index] !== '(') {
                $result .= $prelude[$index];

                $index++;

                continue;
            }

            $start = $index + 1;
            $close = $this->findMatchingParenthesis($prelude, $index);

            if ($close === null) {
                $result .= substr($prelude, $index);

                break;
            }

            $inner   = substr($prelude, $start, $close - $start);

            $result .= '('
                . $this->evaluateFeatureGroup(
                    $inner,
                    $env,
                    $source?->slice($start, $close - $start),
                )
                . ')';

            $index = $close + 1;
        }

        return $result;
    }

    public function normalizePlainCssMediaQueryPrelude(string $prelude): string
    {
        return $this->normalizeMediaQueryPrelude(
            $this->normalizeCssLogicalOperators($prelude),
        );
    }

    public function normalizeCssImportQuery(
        string $import,
        Environment $env,
        bool $canonicalCompressedSyntax = false,
        ?AstNode $origin = null,
    ): string {
        [$source, $query] = $this->splitCssImportSourceAndQuery($import);

        if ($canonicalCompressedSyntax) {
            if (str_starts_with(strtolower($source), 'url(') && str_ends_with($source, ')')) {
                $url    = StringHelper::unquote(trim(substr($source, 4, -1)));
                $source = '"' . StringEscapeDecoder::encodeQuotedContent($url, '"') . '"';
            }

            return $source
                . ($query === '' ? '' : $this->normalizeImportQueryMedia(
                    $query,
                    $env,
                    $origin,
                ));
        }

        if ($query === '') {
            return $import;
        }

        $normalized = $this->normalizeImportQueryMedia($query, $env, $origin);

        return $source . ($normalized === '' ? '' : ' ' . $normalized);
    }

    public function replaceVariableReferencesInText(string $value, Environment $env): string
    {
        $result = '';
        $length = strlen($value);
        $index  = 0;

        while ($index < $length) {
            $pos = strpos($value, '$', $index);

            if ($pos === false) {
                $result .= substr($value, $index);

                break;
            }

            if ($pos > $index) {
                $result .= substr($value, $index, $pos - $index);
            }

            $nameLen = strspn(
                $value,
                'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-.',
                $pos + 1,
            );

            if ($nameLen === 0) {
                $result .= '$';
                $index   = $pos + 1;

                continue;
            }

            $name     = substr($value, $pos + 1, $nameLen);
            $resolved = $this->variables->resolve($name, $env);
            $index    = $pos + 1 + $nameLen;

            if ($resolved instanceof SassString) {
                $result .= $resolved->value;
            } else {
                $result .= $this->formatValue($resolved);
            }
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    public function splitTopLevelByOperator(string $condition, string $operator): array
    {
        $cacheKey = $condition . '|' . $operator;

        /** @var array<string, array<int, string>> $cache */
        static $cache = [];

        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $parts        = [];
        $start        = 0;
        $depth        = 0;
        $length       = strlen($condition);
        $needle       = ' ' . $operator . ' ';
        $needleLength = strlen($needle);

        for ($i = 0; $i < $length; $i++) {
            $char = $condition[$i];

            if (in_array(
                $char,
                ['(', '[', '{'],
                true,
            )) {
                $depth++;

                continue;
            }

            if (in_array(
                $char,
                [')', ']', '}'],
                true,
            )) {
                $depth--;

                continue;
            }

            if ($depth !== 0) {
                continue;
            }

            if (strtolower(substr($condition, $i, $needleLength)) !== $needle) {
                continue;
            }

            $parts[] = trim(substr($condition, $start, $i - $start));
            $start   = $i + $needleLength;
            $i       = $start - 1;
        }

        if ($start === 0) {
            $result = [trim($condition)];
        } else {
            $parts[] = trim(substr($condition, $start));
            $result  = $parts;
        }

        $cache[$cacheKey] = $result;

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function extractStringKeyedArrayItems(mixed $value): array
    {
        /** @var array<int, array<string, mixed>> $items */
        $items = [];

        if (! is_array($value)) {
            return $items;
        }

        foreach ($value as $item) {
            if (! is_array($item)) {
                continue;
            }

            /** @var array<string, mixed> $item */
            $items[] = $item;
        }

        return $items;
    }

    public function isWrappedBySingleOuterParentheses(string $condition): bool
    {
        $condition = trim($condition);

        if (! str_starts_with($condition, '(') || ! str_ends_with($condition, ')')) {
            return false;
        }

        $depth  = 0;
        $length = strlen($condition);

        for ($i = 0; $i < $length; $i++) {
            $char = $condition[$i];

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            }

            if ($depth === 0 && $i < $length - 1) {
                return false;
            }
        }

        return $depth === 0;
    }

    private function unwrapRedundantSupportsParentheses(string $condition): string
    {
        $result = '';
        $length = strlen($condition);
        $index  = 0;

        while ($index < $length) {
            $char = $condition[$index];

            if ($char === '"' || $char === "'") {
                $end = $this->findQuotedLiteralEnd($condition, $index);

                $result .= substr($condition, $index, $end - $index);
                $index   = $end;

                continue;
            }

            if ($char !== '(') {
                $result .= $char;

                $index++;

                continue;
            }

            $closePos = $this->findMatchingParenthesis($condition, $index);

            if ($closePos === null) {
                $result .= substr($condition, $index);

                break;
            }

            if ($this->isSupportsFunctionCall($condition, $index)) {
                $result .= substr($condition, $index, $closePos - $index + 1);
                $index   = $closePos + 1;

                continue;
            }

            $inner = $this->unwrapRedundantSupportsParentheses(substr(
                $condition,
                $index + 1,
                $closePos - $index - 1,
            ), );

            $result .= $this->isWrappedBySingleOuterParentheses(trim($inner))
                ? trim($inner)
                : '(' . $inner . ')';

            $index = $closePos + 1;
        }

        return $result;
    }

    private function findQuotedLiteralEnd(string $text, int $start): int
    {
        $length = strlen($text);
        $quote  = $text[$start];

        for ($i = $start + 1; $i < $length; $i++) {
            if ($text[$i] === '\\') {
                $i++;

                continue;
            }

            if ($text[$i] === $quote) {
                return $i + 1;
            }
        }

        return $length;
    }

    private function unwrapRedundantNotParentheses(string $prelude): string
    {
        $prelude = StringHelper::trimPreservingEscapeTerminator($prelude);

        if ($this->isWrappedBySingleOuterParentheses($prelude)) {
            $inner = trim(substr($prelude, 1, -1));

            if (str_starts_with($inner, 'not ')) {
                return $inner;
            }
        }

        return $prelude;
    }

    private function padMediaQueryOperators(string $prelude): string
    {
        $result = '';
        $length = strlen($prelude);
        $i      = 0;

        while ($i < $length) {
            if ($prelude[$i] === '#' && ($prelude[$i + 1] ?? '') === '{') {
                $depth   = 1;
                $result .= $prelude[$i] . $prelude[$i + 1];

                $i += 2;

                while ($i < $length && $depth > 0) {
                    if ($prelude[$i] === '{') {
                        $depth++;
                    } elseif ($prelude[$i] === '}') {
                        $depth--;
                    }

                    $result .= $prelude[$i];

                    $i++;
                }

                continue;
            }

            if (! ctype_alpha($prelude[$i])) {
                $result .= $prelude[$i];

                $i++;

                continue;
            }

            $start = $i;

            while ($i < $length && ctype_alpha($prelude[$i])) {
                $i++;
            }

            $word = substr($prelude, $start, $i - $start);

            if (
                ! in_array(
                    strtolower($word),
                    ['and', 'or', 'not'],
                    true,
                )
                || $start === 0
                || in_array(
                    $prelude[$start - 1],
                    [')', ']'],
                    true,
                ) === false
            ) {
                $result .= $word;

                continue;
            }

            $result .= ' ' . $word;
        }

        return StringHelper::trimPreservingEscapeTerminator($result);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitCssImportSourceAndQuery(string $import): array
    {
        $trimmed = trim($import);
        $length  = strlen($trimmed);

        if ($length === 0) {
            return ['', ''];
        }

        $char = $trimmed[0];

        if ($char === '"' || $char === "'") {
            $end = $this->findQuotedLiteralEnd($trimmed, 0);
        } elseif (strtolower(substr($trimmed, 0, 4)) === 'url(') {
            $close = $this->findMatchingParenthesis($trimmed, 3);

            if ($close === null) {
                return [$trimmed, ''];
            }

            $end = $close + 1;
        } else {
            return [$trimmed, ''];
        }

        return [substr($trimmed, 0, $end), trim(substr($trimmed, $end))];
    }

    private function normalizeImportQueryMedia(
        string $query,
        Environment $env,
        ?AstNode $origin,
    ): string {
        $protected = [];
        $result    = '';
        $length    = strlen($query);
        $index     = 0;

        while ($index < $length) {
            $char = $query[$index];

            if ($char !== '(') {
                $result .= $char;

                $index++;

                continue;
            }

            $close = $this->findMatchingParenthesis($query, $index);

            if ($close === null) {
                $result .= substr($query, $index);

                break;
            }

            $group = substr($query, $index + 1, $close - $index - 1);

            if ($this->isStaticImportFeatureName($group)) {
                $result .= '(' . $group . ')';
                $index   = $close + 1;

                continue;
            }

            $resolved = $this->resolveImportQueryGroup($group, $env);
            $sentinel = "\x01" . count($protected) . "\x01";

            $protected[$sentinel] = $resolved;

            $result .= '(' . $sentinel . ')';
            $index   = $close + 1;
        }

        $normalized = $this->normalizeMediaQueryPrelude($this->evaluateMediaFeatureOperands(
            $this->resolveDirectivePrelude(
                $result,
                $env,
                $origin,
            ),
            $env,
            $origin,
        ), );

        foreach ($protected as $sentinel => $text) {
            $normalized = str_replace('(' . $sentinel . ')', '(' . $text . ')', $normalized);
        }

        return $normalized;
    }

    private function isStaticImportFeatureName(string $group): bool
    {
        $inner = trim($group);
        $colon = $this->findTopLevelColon($inner);

        if ($colon === null || $colon === 0) {
            return false;
        }

        $name     = substr($inner, 0, $colon);
        $length   = strlen($name);
        $hasAlpha = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $name[$i];

            if (ctype_alpha($char) || $char === '-' || $char === '_' || $char === '*') {
                $hasAlpha = $hasAlpha || ctype_alpha($char);

                continue;
            }

            return false;
        }

        return $hasAlpha;
    }

    private function resolveImportQueryGroup(string $group, Environment $env): string
    {
        $inner = trim($group);

        if ($inner === '') {
            return '';
        }

        $resolved = trim($this->interpolation->interpolateText($inner, $env));
        $resolved = trim($this->replaceVariableReferencesInText($resolved, $env));

        if (StringHelper::isQuoted($resolved)) {
            $resolved = StringHelper::unquote($resolved);
        }

        return $resolved;
    }

    private function normalizeSupportsFeatureDeclarations(
        string $condition,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        $result = '';
        $offset = 0;
        $length = strlen($condition);

        while ($offset < $length) {
            $openPos = strpos($condition, '(', $offset);

            if ($openPos === false) {
                $result .= $this->stripComments(substr($condition, $offset));

                break;
            }

            $before   = $this->stripComments(substr($condition, $offset, $openPos - $offset));
            $closePos = $this->findMatchingParenthesis($condition, $openPos);

            if ($closePos === null) {
                $result .= $before . substr($condition, $openPos);

                break;
            }

            $inner = substr($condition, $openPos + 1, $closePos - $openPos - 1);

            if ($this->isSupportsFunctionCall($condition, $openPos)) {
                $result .= $before . '(' . $this->stripLeadingSilentComment($inner) . ')';
            } else {
                $result .= $before
                    . '('
                    . $this->normalizeSupportsGroup(
                        $inner,
                        $env,
                        $source?->slice($openPos + 1, $closePos - $openPos - 1),
                    )
                    . ')';
            }

            $offset = $closePos + 1;
        }

        return $result;
    }

    private function findMatchingParenthesis(string $text, int $openPos): ?int
    {
        $depth  = 0;
        $length = strlen($text);

        for ($i = $openPos; $i < $length; $i++) {
            $char = $text[$i];

            if ($char === '"' || $char === "'") {
                $i = $this->findQuotedLiteralEnd($text, $i) - 1;

                continue;
            }

            if ($char === '(') {
                $depth++;

                continue;
            }

            if ($char === ')') {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    private function isSupportsFunctionCall(string $condition, int $openPos): bool
    {
        if ($openPos === 0) {
            return false;
        }

        $preceding = $condition[$openPos - 1];

        return ctype_alpha($preceding) || $preceding === '_' || $preceding === '-';
    }

    private function normalizeSupportsGroup(
        string $inner,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        $declaration = $this->normalizeSupportsDeclarationInner($inner, $env, $source);

        if ($declaration !== null) {
            return $declaration;
        }

        $stripped = $this->stripLeadingCommentAndWhitespace($inner);

        if (str_starts_with($stripped, '(') || $this->startsWithNot($stripped)) {
            return $this->normalizeSupportsFeatureDeclarations(
                $stripped,
                $env,
                $this->parser->locate($stripped, $source),
            );
        }

        return $stripped;
    }

    private function stripLeadingCommentAndWhitespace(string $text): string
    {
        $ltrimmed = ltrim($text);

        if (str_starts_with($ltrimmed, '//')) {
            $newlinePos = strpos($ltrimmed, "\n");

            if ($newlinePos === false) {
                return '';
            }

            $ltrimmed = ltrim(substr($ltrimmed, $newlinePos + 1));
        }

        // Strip leading /* ... */
        if (str_starts_with($ltrimmed, '/*')) {
            $endPos = strpos($ltrimmed, '*/');

            if ($endPos !== false) {
                $ltrimmed = ltrim(substr($ltrimmed, $endPos + 2));
            }
        }

        return $ltrimmed;
    }

    private function stripLeadingSilentComment(string $inner): string
    {
        if (! str_starts_with($inner, '//')) {
            return $inner;
        }

        $newlinePos = strpos($inner, "\n");

        if ($newlinePos === false) {
            return '';
        }

        return substr($inner, $newlinePos);
    }

    private function normalizeSupportsDeclarationInner(
        string $inner,
        Environment $env,
        ?SourceSpan $source,
    ): ?string {
        $trimmed  = ltrim($inner);
        $colonPos = $this->findTopLevelColon($trimmed);

        if ($colonPos === null) {
            return null;
        }

        $name = trim($this->stripComments(substr($trimmed, 0, $colonPos)));

        if ($name === '') {
            return null;
        }

        // Custom properties (--*): preserve raw value structure
        if (str_starts_with($name, '--')) {
            if (! $this->isValidSupportsFeatureName($name)) {
                return null;
            }

            // colonPos is relative to $trimmed; the raw value starts right after the colon
            $rawValue = substr($trimmed, $colonPos + 1);
            $value    = $this->normalizeCustomPropertyValue($rawValue);

            return $name . ':' . $value;
        }

        $value = trim($this->stripComments(substr($trimmed, $colonPos + 1)));

        if ($value === '') {
            return null;
        }

        return $this->resolveSupportsDeclarationPart($name, $env, $source)
            . ': '
            . $this->resolveSupportsDeclarationPart(
                $value,
                $env,
                $this->parser->locate($trimmed, $source)?->slice($colonPos + 1),
            );
    }

    private function findTopLevelColon(string $text): ?int
    {
        $depth  = 0;
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($char === '"' || $char === "'") {
                $i = $this->findQuotedLiteralEnd($text, $i) - 1;

                continue;
            }

            if ($char === '(' || $char === '[') {
                $depth++;
            } elseif ($char === ')' || $char === ']') {
                $depth--;
            } elseif ($char === ':' && $depth === 0) {
                return $i;
            }
        }

        return null;
    }

    private function resolveSupportsDeclarationPart(
        string $part,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        if (! $this->hasTopLevelArithmeticOperator($part)) {
            return $this->replaceVariableReferencesInText($part, $env);
        }

        $evaluated = $this->formatSupportsExpression($part, $env, $source);

        if ($evaluated !== null && ! $this->hasTopLevelArithmeticOperator($evaluated)) {
            return $evaluated;
        }

        $resolved = $evaluated ?? $this->replaceVariableReferencesInText($part, $env);

        do {
            $previous = $resolved;
            $resolved = $this->collapsePlusConcatenation($resolved);
        } while ($resolved !== $previous);

        return $resolved;
    }

    private function formatSupportsExpression(
        string $expression,
        Environment $env,
        ?SourceSpan $source,
    ): ?string {
        try {
            $node = $this->parser->parseIn($expression, $source);

            return $this->formatValue($this->valueEvaluator->evaluate($node, $env));
        } catch (SassThrowable) {
            return null;
        }
    }

    private function hasTopLevelArithmeticOperator(string $text): bool
    {
        $depth  = 0;
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($char === '"' || $char === "'") {
                $i = $this->findQuotedLiteralEnd($text, $i) - 1;

                continue;
            }

            if ($char === '(' || $char === '[') {
                $depth++;

                continue;
            }

            if ($char === ')' || $char === ']') {
                $depth--;

                continue;
            }

            if (
                $depth === 0
                && $i > 0
                && isset($text[$i + 1])
                && $text[$i - 1] === ' '
                && $text[$i + 1] === ' '
                && in_array(
                    $char,
                    ['+', '-', '*', '/', '%'],
                    true,
                )
            ) {
                return true;
            }
        }

        return false;
    }

    private function normalizeCustomPropertyValue(string $value): string
    {
        $result = '';
        $length = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($char === "\n" || $char === "\r") {
                // Skip \r\n as a single newline
                if ($char === "\r" && $i + 1 < $length && $value[$i + 1] === "\n") {
                    ++$i;
                }

                // Also strip the whitespace character immediately before the newline
                if ($result !== '') {
                    $lastChar = $result[strlen($result) - 1];

                    if ($lastChar === ' ' || $lastChar === "\t") {
                        $result = substr($result, 0, -1);
                    }
                }

                continue;
            }

            $result .= $char;
        }

        return $result;
    }

    private function stripComments(string $text): string
    {
        $result = '';
        $length = strlen($text);
        $i      = 0;

        while ($i < $length) {
            if ($text[$i] === '/' && $i + 1 < $length && $text[$i + 1] === '*') {
                $end = strpos($text, '*/', $i + 2);

                if ($end !== false) {
                    $i = $end + 2;

                    continue;
                }

                break;
            }

            if ($text[$i] === '/' && $i + 1 < $length && $text[$i + 1] === '/') {
                $newlinePos = strpos($text, "\n", $i);

                if ($newlinePos !== false) {
                    $i = $newlinePos + 1;
                } else {
                    $i += 2;
                }

                continue;
            }

            $result .= $text[$i];

            $i++;
        }

        return $result;
    }

    private function isValidSupportsFeatureName(string $name): bool
    {
        $nameLength = strlen($name);

        for ($i = 1; $i < $nameLength; $i++) {
            $char = $name[$i];

            if (
                ! ctype_alpha($char)
                && ! ctype_digit($char)
                && $char !== '_'
                && $char !== '-'
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseSupportsExpression(string $expression): array
    {
        $expression = trim($expression);
        $orParts    = $this->splitTopLevelByOperator($expression, 'or');

        if (count($orParts) > 1) {
            return $this->makeSupportsBinaryNode('or', $orParts);
        }

        $andParts = $this->splitTopLevelByOperator($expression, 'and');

        if (count($andParts) > 1) {
            return $this->makeSupportsBinaryNode('and', $andParts);
        }

        if ($this->startsWithNot($expression)) {
            return [
                'type'  => 'not',
                'child' => $this->parseSupportsExpression($this->stripNotPrefix($expression)),
            ];
        }

        if ($this->isWrappedBySingleOuterParentheses($expression)) {
            $inner = trim(substr($expression, 1, -1));

            if ($this->hasTopLevelLogicalOperator($inner) || $this->startsWithNot($inner)) {
                $node = $this->parseSupportsExpression($inner);

                $node['grouped'] = true;

                return $node;
            }
        }

        return ['type' => 'atom', 'value' => $expression];
    }

    /**
     * @param array<int, string> $parts
     * @return array<string, mixed>
     */
    private function makeSupportsBinaryNode(string $operator, array $parts): array
    {
        /** @var array<int, array<string, mixed>> $children */
        $children = [];

        foreach ($parts as $part) {
            $node = $this->parseSupportsExpression($part);

            if (($node['type'] ?? null) === $operator) {
                $typedChildren = $this->extractStringKeyedArrayItems($node['children'] ?? null);

                foreach ($typedChildren as $child) {
                    $children[] = $child;
                }

                continue;
            }

            $children[] = $node;
        }

        return ['type' => $operator, 'children' => $children];
    }

    /**
     * @param array<string, mixed> $node
     */
    private function renderSupportsExpression(array $node, bool $isTopLevel = false): string
    {
        $type = 'atom';

        if (isset($node['type']) && is_string($node['type'])) {
            $type = $node['type'];
        }

        if ($type === 'atom') {
            $value = '';

            if (isset($node['value']) && is_string($node['value'])) {
                $value = $node['value'];
            }

            return trim($value);
        }

        if ($type === 'not') {
            $childNode = ['type' => 'atom', 'value' => ''];

            if (isset($node['child']) && is_array($node['child'])) {
                /** @var array<string, mixed> $childNode */
                $childNode = $node['child'];
            }

            $inner = $this->renderSupportsExpression($childNode);
            $text  = 'not ' . $inner;

            if (! $isTopLevel) {
                return '(' . $text . ')';
            }

            return $text;
        }

        $joiner     = $type === 'or' ? ' or ' : ' and ';
        $parts      = [];
        $childNodes = [];

        if (isset($node['children']) && is_array($node['children'])) {
            $childNodes = $this->extractStringKeyedArrayItems($node['children']);
        }

        foreach ($childNodes as $child) {
            /** @var array<string, mixed> $child */
            $childText = $this->renderSupportsExpression($child);
            $childType = 'atom';

            if (isset($child['type']) && is_string($child['type'])) {
                $childType = $child['type'];
            }

            $needsParentheses = false;

            if (
                $childType === 'not'
                || (
                    $type === 'or'
                    && $childType === 'and'
                )
                || (
                    $type === 'and'
                    && $childType === 'or'
                )
            ) {
                $needsParentheses = true;
            }

            if ($needsParentheses && ! $this->isWrappedBySingleOuterParentheses($childText)) {
                $childText = '(' . $childText . ')';
            }

            $parts[] = $childText;
        }

        $text = implode($joiner, $parts);

        if (! $isTopLevel && ($node['grouped'] ?? false) === true) {
            return '(' . $text . ')';
        }

        return $text;
    }

    private function evaluateFeatureGroup(
        string $inner,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        $inner  = trim($inner);
        $source = $this->parser->locate($inner, $source);

        if (
            StringHelper::isQuoted($inner)
            && $this->findQuotedLiteralEnd($inner, 0) === strlen($inner)
        ) {
            return StringHelper::unquote($inner);
        }

        [$parts, $ops] = $this->splitMediaFeatureRange($inner);

        if ($ops !== []) {
            $offset = 0;
            $result = $this->evaluateFeatureOperand(
                $parts[0],
                $env,
                $this->parser->nextSpan(
                    $parts[0],
                    $source,
                    $offset,
                ),
            );

            for ($i = 1, $n = count($parts); $i < $n; $i++) {
                $result .= ' '
                    . $ops[$i - 1]
                    . ' '
                    . $this->evaluateFeatureOperand(
                        $parts[$i],
                        $env,
                        $this->parser->nextSpan(
                            $parts[$i],
                            $source,
                            $offset,
                        ),
                    );
            }

            return $result;
        }

        $colonPos = $this->findTopLevelColon($inner);

        if ($colonPos !== null) {
            $name  = trim(substr($inner, 0, $colonPos));
            $value = trim(substr($inner, $colonPos + 1));

            return $name
                . ': '
                . $this->evaluateFeatureOperand(
                    $value,
                    $env,
                    $source?->slice($colonPos + 1),
                );
        }

        return $inner;
    }

    private function evaluateFeatureOperand(
        string $operand,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        $trimmed = trim($operand);

        if (! $this->shouldEvaluateFeatureOperand($trimmed)) {
            return $trimmed;
        }

        $valueNode = $this->parser->parseIn($trimmed, $source);
        $evaluated = $this->valueEvaluator->evaluate($valueNode, $env);
        $formatted = $this->formatValue($evaluated);

        if (trim($formatted) !== '') {
            return $formatted;
        }

        return $trimmed;
    }

    private function shouldEvaluateFeatureOperand(string $operand): bool
    {
        $length     = strlen($operand);
        $quote      = '';
        $whitespace = [' ', "\t", "\n", "\r", "\f"];

        for ($i = 0; $i < $length; $i++) {
            if (StringHelper::consumeQuotedChar($operand, $i, $quote)) {
                continue;
            }

            $char = $operand[$i];
            if ($char === '(' || $char === '[' || $char === '+' || $char === '*') {
                return true;
            }

            if (
                ($char === '-'
                    || $char === '/')
                && $i > 0
                && $i + 1 < $length
                && in_array($operand[$i - 1], $whitespace, true)
                && in_array($operand[$i + 1], $whitespace, true)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: non-empty-list<string>, 1: list<string>}
     */
    private function splitMediaFeatureRange(string $text): array
    {
        $length   = strlen($text);
        $parts    = [];
        $ops      = [];
        $depth    = 0;
        $brackets = 0;
        $quote    = '';
        $start    = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if (StringHelper::consumeQuotedChar($text, $i, $quote)) {
                continue;
            }

            if ($char === '(') {
                $depth++;

                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);

                continue;
            }

            if ($char === '[') {
                $brackets++;

                continue;
            }

            if ($char === ']') {
                $brackets = max(0, $brackets - 1);

                continue;
            }

            if ($depth !== 0 || $brackets !== 0 || ! in_array(
                $char,
                ['<', '>', '='],
                true,
            )) {
                continue;
            }

            $opLength = $char !== '=' && ($text[$i + 1] ?? '') === '=' ? 2 : 1;
            $before   = $i > 0 ? $text[$i - 1] : ' ';
            $after    = $text[$i + $opLength] ?? '';

            if (
                $before < "\x80"
                && (
                    ctype_space($before)
                    || $before === '('
                )
                && (
                    $after === ' '
                    || $after === '('
                )
            ) {
                $parts[] = trim(substr($text, $start, $i - $start));
                $ops[]   = substr($text, $i, $opLength);
                $start   = $i + $opLength;
                $i       = $start - 1;
            }
        }

        if ($parts === []) {
            return [[$text], []];
        }

        $parts[] = trim(substr($text, $start));

        return [$parts, $ops];
    }

    private function collapsePlusConcatenation(string $value): string
    {
        $result = '';
        $length = strlen($value);
        $index  = 0;

        while ($index < $length) {
            if ($value[$index] === '(') {
                $isFunction = $index > 0 && (
                    ctype_alpha($value[$index - 1])
                    || $value[$index - 1] === '_'
                    || $value[$index - 1] === '-'
                );

                if ($isFunction) {
                    $depth = 1;
                    $start = $index;

                    $index++;

                    while ($index < $length && $depth > 0) {
                        if ($value[$index] === '(') {
                            $depth++;
                        } elseif ($value[$index] === ')') {
                            $depth--;
                        }

                        $index++;
                    }

                    $result .= substr($value, $start, $index - $start);

                    continue;
                }

                $result .= $value[$index];

                $index++;

                continue;
            }

            if (! $this->isVariableNameChar($value[$index])) {
                $result .= $value[$index];

                $index++;

                continue;
            }

            $left   = '';
            $cursor = $index;

            while ($cursor < $length && $this->isVariableNameChar($value[$cursor])) {
                $left .= $value[$cursor];

                $cursor++;
            }

            $spaceCursor = $cursor;

            while ($spaceCursor < $length && $value[$spaceCursor] === ' ') {
                $spaceCursor++;
            }

            if ($spaceCursor >= $length || $value[$spaceCursor] !== '+') {
                $result .= $left;
                $index   = $cursor;

                continue;
            }

            $spaceCursor++;

            while ($spaceCursor < $length && $value[$spaceCursor] === ' ') {
                $spaceCursor++;
            }

            if ($spaceCursor >= $length || ! $this->isVariableNameChar($value[$spaceCursor])) {
                $result .= $left;
                $result .= substr($value, $cursor, $spaceCursor - $cursor);
                $index   = $spaceCursor;

                continue;
            }

            $right       = '';
            $rightCursor = $spaceCursor;

            while ($rightCursor < $length && $this->isVariableNameChar($value[$rightCursor])) {
                $right .= $value[$rightCursor];

                $rightCursor++;
            }

            $result .= $left . $right;
            $index   = $rightCursor;
        }

        return $result;
    }

    private function isVariableNameChar(string $char): bool
    {
        return ctype_alpha($char)
            || ctype_digit($char)
            || $char === '_'
            || $char === '-'
            || $char === '.';
    }

    private function hasTopLevelLogicalOperator(string $condition): bool
    {
        if (count($this->splitTopLevelByOperator($condition, 'and')) > 1
            || count($this->splitTopLevelByOperator($condition, 'or')) > 1) {
            return true;
        }

        if ($this->isWrappedBySingleOuterParentheses($condition)) {
            $inner = trim(substr($condition, 1, -1));

            return $this->hasTopLevelLogicalOperator($inner);
        }

        return false;
    }

    private function normalizeCssLogicalOperators(string $value): string
    {
        $result             = '';
        $length             = strlen($value);
        $index              = 0;
        $interpolationDepth = 0;

        while ($index < $length) {
            $char = $value[$index];

            if ($char === '"' || $char === "'") {
                $end     = $this->findQuotedLiteralEnd($value, $index);
                $result .= substr($value, $index, $end - $index);
                $index   = $end;

                continue;
            }

            if (
                $char === '{'
                && (
                    $interpolationDepth > 0
                    || (
                        $index > 0
                        && $value[$index - 1] === '#'
                    )
                )
            ) {
                $interpolationDepth++;
            } elseif ($char === '}' && $interpolationDepth > 0) {
                $interpolationDepth--;
            }

            if ($interpolationDepth > 0) {
                $result .= $char;

                $index++;

                continue;
            }

            if (! ctype_alpha($char)) {
                $result .= $char;

                $index++;

                continue;
            }

            $start = $index;

            while ($index < $length && ctype_alpha($value[$index])) {
                $index++;
            }

            $word = substr($value, $start, $index - $start);

            $result .= in_array(
                strtolower($word),
                ['and', 'or', 'not'],
                true,
            )
                ? strtolower($word)
                : $word;
        }

        return $result;
    }

    private function collapseNegatedGeneralQueries(string $prelude): string
    {
        $result = '';
        $length = strlen($prelude);
        $index  = 0;

        while ($index < $length) {
            $char = $prelude[$index];

            if ($char === '"' || $char === "'") {
                $end     = $this->findQuotedLiteralEnd($prelude, $index);
                $result .= substr($prelude, $index, $end - $index);
                $index   = $end;

                continue;
            }

            if ($char === '#' && ($prelude[$index + 1] ?? '') === '{') {
                $end     = $this->skipInterpolationSpan($prelude, $index);
                $result .= substr($prelude, $index, $end - $index);
                $index   = $end;

                continue;
            }

            if ($char === '(') {
                $close = $this->findMatchingParenthesis($prelude, $index);

                if ($close !== null) {
                    $inner = $this->collapseNegatedGeneralQueries(substr(
                        $prelude,
                        $index + 1,
                        $close - $index - 1,
                    ), );

                    $collapsed = $this->collapseNegatedGroupContent($inner);

                    if ($collapsed !== $inner) {
                        $result .= $collapsed;

                        $index = $close + 1;

                        continue;
                    }

                    $result .= '(' . $inner . ')';
                    $index   = $close + 1;

                    continue;
                }
            }

            $result .= $char;

            $index++;
        }

        return $result;
    }

    private function collapseNegatedGroupContent(string $inner): string
    {
        $trimmed = trim($inner);
        $length  = strlen($trimmed);

        if (
            $length < 5
            || strtolower(substr($trimmed, 0, 3)) !== 'not'
            || strspn($trimmed, " \t\r\n", 3) === 3
        ) {
            return $inner;
        }

        $rest = ltrim(substr($trimmed, 3));

        if (! str_starts_with($rest, '(')) {
            return $inner;
        }

        if ($this->findMatchingParenthesis($rest, 0) !== strlen($rest) - 1) {
            return $inner;
        }

        $parts = $this->splitTopLevelByOperator(trim(substr($rest, 1, -1)), 'and');
        $kept  = [];

        foreach ($parts as $part) {
            if ($part !== '' && $part[0] === '(') {
                $kept[] = $part;
            }
        }

        if ($kept === []) {
            return $inner;
        }

        return 'not ' . implode(' and ', $kept);
    }

    private function skipInterpolationSpan(string $text, int $start): int
    {
        $depth  = 0;
        $length = strlen($text);

        for ($i = $start + 1; $i < $length; $i++) {
            if ($text[$i] === '{') {
                $depth++;

                continue;
            }

            if ($text[$i] === '}') {
                $depth--;

                if ($depth === 0) {
                    return $i + 1;
                }
            }
        }

        return $length;
    }

    private function startsWithNot(string $text): bool
    {
        $collapsed = CssPreludeWhitespace::collapse($text);

        return str_starts_with(strtolower($collapsed), 'not ');
    }

    private function stripNotPrefix(string $text): string
    {
        return trim(substr(CssPreludeWhitespace::collapse($text), 4));
    }
}
