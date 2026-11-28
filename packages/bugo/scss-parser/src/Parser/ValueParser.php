<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\Lexer\TokenStream;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\DeprecatedExpressionNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser\Support\CssColorLiteral;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;

use function abs;
use function count;
use function ctype_digit;
use function ctype_space;
use function ctype_xdigit;
use function dechex;
use function hexdec;
use function in_array;
use function max;
use function min;
use function ord;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strpbrk;
use function strrpos;
use function strtolower;
use function substr;
use function trim;

final readonly class ValueParser implements
    CallableDirectiveValueContextInterface,
    FunctionCallParsingContextInterface,
    ModuleDirectiveContextInterface,
    RuleParserValueContextInterface
{
    private const MAX_SAFE_INTEGER = 9007199254740991;

    private FunctionCallParser $functions;

    public function __construct(
        private TokenStream $stream,
        InlineValueParserInterface $inlineValueParser,
    ) {
        $this->functions = new FunctionCallParser($this->stream, $inlineValueParser, $this);
    }

    public function parseValue(): AstNode
    {
        return $this->parseValueOrEmptyList([
            TokenType::SEMICOLON,
            TokenType::RBRACE,
            TokenType::RPAREN,
        ]);
    }

    /**
     * @param array<int, TokenType> $stopTokens
     */
    public function parseValueUntil(array $stopTokens): ?AstNode
    {
        $this->stream->skipWhitespace();

        $groups               = [];
        $currentGroup         = [];
        $deprecatedExpression = null;

        while (! $this->stream->isEof()) {
            $hasLeadingWhitespace = $this->stream->is(TokenType::WHITESPACE);

            $this->stream->skipWhitespace();

            while ($this->stream->is(TokenType::COMMENT_LOUD) || $this->stream->is(
                TokenType::COMMENT_PRESERVED,
            )) {
                $this->stream->advance();
                $this->stream->skipWhitespace();
            }

            $currentType = $this->stream->current()->type;

            if (in_array($currentType, $stopTokens, true)) {
                return $this->wrapDeprecatedExpression(
                    $currentGroup !== [] ? [...$groups, $currentGroup] : $groups,
                    $deprecatedExpression,
                );
            }

            if ($currentType === TokenType::COMMA) {
                if (! empty($currentGroup)) {
                    $groups[] = $currentGroup;
                }

                $currentGroup = [];

                $this->stream->advance();

                continue;
            }

            $moduleVar = $this->tryParseModuleVariable();

            if ($moduleVar !== null) {
                $currentGroup[] = $moduleVar;

                continue;
            }

            $value = $this->parseSingleValue();

            if ($value !== null) {
                $currentGroup[] = $value;
            } else {
                $operatorToken = $this->stream->current();
                $word          = $this->parseOperatorOrKeyword();

                if ($word !== '') {
                    if (
                        ($word === '-'
                            || $word === '+')
                        && $hasLeadingWhitespace
                        && ! $this->stream->is(TokenType::WHITESPACE)
                        && ! empty($currentGroup)
                    ) {
                        $deprecatedExpression = [
                            'message' => 'This expression will be parsed differently in a future release. '
                                . "Write \"a $word b\" for subtraction or \"a ({$word}b)\" for a list.",
                            'line'    => $operatorToken->line,
                            'column'  => $operatorToken->column,
                            'offset'  => $operatorToken->start,
                        ];
                    }

                    $currentGroup[] = new StringNode($word, isSlashOperator: $word === '/');
                } else {
                    break;
                }
            }
        }

        if (! empty($currentGroup)) {
            $groups[] = $currentGroup;
        }

        return $this->wrapDeprecatedExpression($groups, $deprecatedExpression);
    }

    public function parseOperatorOrKeyword(): string
    {
        if ($this->stream->match(
            TokenType::EQUALS,
            TokenType::NOT_EQUALS,
            TokenType::LESS_THAN_EQUALS,
            TokenType::GREATER_THAN_EQUALS,
            TokenType::LESS_THAN,
            TokenType::GREATER_THAN,
            TokenType::PLUS,
            TokenType::MINUS,
            TokenType::STAR,
            TokenType::SLASH,
            TokenType::PERCENT,
        )) {
            $value = $this->stream->current()->value;

            $this->stream->advance();

            return $value;
        }

        if (
            $this->stream->is(TokenType::IDENTIFIER)
            && in_array(
                $this->stream->current()->value,
                ['and', 'or', 'not'],
                true,
            )
        ) {
            $value = $this->stream->current()->value;

            $this->stream->advance();

            return $value;
        }

        return '';
    }

    public function parseSingleValue(): ?AstNode
    {
        $this->stream->skipWhitespace();

        $start = $this->stream->current()->start;
        $value = $this->readSingleValue();

        if (
            $value !== null
            && (
                $this->stream->isReparsing()
                || ($value instanceof StringNode && str_contains($value->value, '#{'))
            )
        ) {
            return $this->stream->record($value, $start);
        }

        return $value;
    }

    private function readSingleValue(): ?AstNode
    {
        if ($this->stream->isEof()) {
            return null;
        }

        if (
            $this->stream->is(TokenType::PLUS)
            && $this->stream->peek()->type === TokenType::IDENTIFIER
            && $this->stream->peek(2)->type === TokenType::LPAREN
        ) {
            $this->stream->advance();

            $identifier = $this->functions->parseIdentifierOrFunction();

            if ($identifier instanceof FunctionNode) {
                return new FunctionNode(
                    '+' . $identifier->name,
                    $identifier->arguments,
                    $identifier->line,
                );
            }
        }

        $interpolatedIdentifier = $this->tryParseInterpolatedIdentifierString();

        if ($interpolatedIdentifier !== null) {
            if ($this->stream->is(TokenType::LPAREN)) {
                return $this->functions->parseFunctionFromInterpolatedName(
                    $interpolatedIdentifier,
                );
            }

            return $interpolatedIdentifier;
        }

        $type = $this->stream->current()->type;

        if ($type === TokenType::IDENTIFIER) {
            return $this->functions->parseIdentifierOrFunction();
        }

        if ($type === TokenType::NUMBER) {
            return $this->parseNumber();
        }

        if ($type === TokenType::DOLLAR) {
            return $this->parseVariableReference();
        }

        if ($type === TokenType::STRING) {
            $token = $this->stream->current();

            $this->stream->advance();

            return new StringNode($token->value, true, $token->line, $token->column);
        }

        if (
            $type === TokenType::HASH
            && $this->stream->peek()->type === TokenType::HASH
            && $this->stream->peek(2)->type === TokenType::LBRACE
        ) {
            $this->stream->advance();

            $interpolation = $this->parseHashInterpolationString();

            return new StringNode('#' . $interpolation->value);
        }

        if ($type === TokenType::HASH) {
            $token = $this->stream->current();

            $this->stream->advance();

            if (CssColorLiteral::isHexColorDigits($token->value)) {
                return new ColorNode('#' . $token->value, $token->line, $token->column);
            }

            return new StringNode(
                '#' . $token->value,
                line: $token->line,
                column: $token->column,
            );
        }

        if ($type === TokenType::CSS_VARIABLE) {
            $token = $this->stream->current();

            $this->stream->advance();

            if ($this->stream->is(TokenType::LPAREN)) {
                return $this->functions->parseFunctionFromName($token->value);
            }

            return new StringNode($token->value);
        }

        if ($type === TokenType::AMPERSAND) {
            $this->stream->advance();

            return new StringNode('&');
        }

        if ($type === TokenType::EXCLAMATION) {
            $savedPosition = $this->stream->getPosition();

            $this->stream->advance();
            $this->stream->skipWhitespace();

            if (
                $this->stream->is(TokenType::IDENTIFIER)
                && strtolower($this->stream->current()->value) === 'important'
            ) {
                $this->stream->advance();

                return new StringNode('!important');
            }

            $this->stream->setPosition($savedPosition);

            return null;
        }

        if ($type === TokenType::LPAREN) {
            return $this->parseParenthesizedValue();
        }

        if ($type === TokenType::LBRACKET) {
            return $this->parseBracketedListValue();
        }

        return null;
    }

    public function parseVariableReference(): VariableReferenceNode
    {
        $this->stream->advance();

        $name = $this->consumeIdentifier();

        return new VariableReferenceNode($name);
    }

    public function parseNumber(): NumberNode
    {
        $token = $this->stream->current();

        $this->stream->advance();

        $value = $token->value;
        $unit  = null;

        $numberLength = $this->readNumericPrefixLength($value);
        $numberPart   = substr($value, 0, $numberLength);
        $unitPart     = substr($value, $numberLength);

        if ($unitPart !== '') {
            $unit = $this->decodeEscapedUnit($unitPart);
        }

        if (in_array(
            $numberPart,
            ['', '-', '+'],
            true,
        )) {
            $number = 0;
        } elseif (str_contains($numberPart, '.') || str_contains(
            $numberPart,
            'e',
        ) || str_contains($numberPart, 'E')) {
            $number = (float) $numberPart;
        } else {
            $intValue = (int) $numberPart;

            if ($intValue != $numberPart || abs((float) $intValue) > self::MAX_SAFE_INTEGER) {
                $number = (float) $numberPart;
            } elseif ($intValue === 0 && str_starts_with($numberPart, '-')) {
                $number = -0.0;
            } else {
                $number = $intValue;
            }
        }

        return new NumberNode($number, $unit);
    }

    public function parseParenthesizedValue(): AstNode
    {
        $this->stream->expect(TokenType::LPAREN);
        $this->stream->skipWhitespace();

        if ($this->stream->consume(TokenType::RPAREN)) {
            return new MapNode([], true);
        }

        $items = [];
        $pairs = [];

        $hasMapPairs = false;
        $sawComma    = false;

        while (! $this->stream->isEof()) {
            $this->stream->skipWhitespace();

            if ($this->stream->consume(TokenType::RPAREN)) {
                break;
            }

            if ($this->stream->is(TokenType::COMMA)) {
                $sawComma = true;

                $this->stream->advance();

                continue;
            }

            $entry = $this->parseParenthesizedEntry();

            if ($entry === null) {
                break;
            }

            $this->stream->skipWhitespace();

            if ($this->stream->consume(TokenType::COLON)) {
                $hasMapPairs = true;

                $this->stream->skipWhitespace();

                $value   = $this->parseParenthesizedMapValue();
                $pairs[] = new MapPair($entry, $value);
            } else {
                $items[] = $entry;
            }

            $this->stream->skipWhitespace();

            if ($this->stream->is(TokenType::COMMA)) {
                $sawComma = true;

                $this->stream->advance();

                continue;
            }

            if ($this->stream->is(TokenType::RPAREN)) {
                $this->stream->advance();

                break;
            }
        }

        if ($hasMapPairs) {
            return new MapNode($pairs);
        }

        if (count($items) === 1 && $sawComma) {
            return new ListNode(
                [$items[0]],
                'comma',
                false,
                1,
            );
        }

        if (count($items) === 1) {
            $singleItem = $items[0];

            if ($singleItem instanceof ListNode
                && $singleItem->separator === 'space'
                && count($singleItem->items) === 3
            ) {
                $first = $singleItem->items[0];
                $mid   = $singleItem->items[1];
                $last  = $singleItem->items[2];

                if ($first instanceof NumberNode
                    && $mid instanceof StringNode
                    && $mid->value === '/'
                    && $last instanceof NumberNode
                ) {
                    $singleItem->bracketed = true;
                }
            }

            if (! $singleItem instanceof ListNode) {
                if ($singleItem instanceof NullNode) {
                    return $singleItem;
                }

                if (
                    $singleItem instanceof NumberNode
                    || $singleItem instanceof FunctionNode
                ) {
                    $singleItem->parenthesized++;
                } else {
                    return new ListNode(
                        [$singleItem],
                        'space',
                        false,
                        1,
                    );
                }

                return $singleItem;
            }

            $singleItem->parenthesized++;

            return $singleItem;
        }

        return new ListNode($items, 'comma', false, 1);
    }

    public function parseBracketedListValue(): AstNode
    {
        $this->stream->expect(TokenType::LBRACKET);

        $items    = [];
        $hasComma = false;

        while (! $this->stream->isEof()) {
            $this->stream->skipWhitespace();

            if ($this->stream->consume(TokenType::RBRACKET)) {
                break;
            }

            $value = $this->parseValueUntil([TokenType::COMMA, TokenType::RBRACKET]);

            if ($value !== null) {
                $items[] = $value;
            }

            $this->stream->skipWhitespace();

            if ($this->stream->is(TokenType::COMMA)) {
                $hasComma = true;

                $this->stream->advance();

                continue;
            }

            if ($this->stream->consume(TokenType::RBRACKET)) {
                break;
            }

            if ($value === null) {
                break;
            }
        }

        return new ListNode($items, $hasComma ? 'comma' : 'space', true);
    }

    public function parseString(): string
    {
        return TokenStreamHelper::parseStringToken($this->stream);
    }

    /**
     * @return array<int, AstNode>
     */
    public function parseArgumentList(): array
    {
        $this->stream->advance();

        $arguments      = [];
        $namedArguments = [];

        while (! $this->stream->isEof()) {
            $startPosition = $this->stream->getPosition();

            $this->stream->skipWhitespace();

            if ($this->stream->consume(TokenType::RPAREN)) {
                break;
            }

            if ($this->stream->is(TokenType::COMMA)) {
                $this->stream->advance();

                continue;
            }

            $argumentToken = $this->stream->consume(TokenType::DOLLAR);

            if ($argumentToken !== null) {
                $name = $this->consumeIdentifier();

                $this->stream->skipWhitespaceAndComments();

                if ($this->stream->consume(TokenType::COLON)) {
                    $name = TokenStreamHelper::registerNamedArgument(
                        $name,
                        $namedArguments,
                        $argumentToken,
                    );

                    $this->stream->skipWhitespace();

                    $value       = $this->parseCommaSeparatedValueOrEmptyList();
                    $arguments[] = new NamedArgumentNode($name, $value);

                    $this->consumeArgumentSeparator();

                    continue;
                }

                $this->stream->setPosition($startPosition);
            }

            $argument = $this->parseCommaSeparatedValueOrEmptyList();

            if (TokenStreamHelper::consumeEllipsis($this->stream)) {
                $argument = new SpreadArgumentNode($argument);
            }

            $arguments[] = $argument;

            $this->consumeArgumentSeparator();

            if ($this->stream->getPosition() === $startPosition) {
                break;
            }
        }

        return $arguments;
    }

    /**
     * @return array{default: bool, global: bool, important: bool}
     */
    public function parseValueModifiers(): array
    {
        $modifiers = [
            'default'   => false,
            'global'    => false,
            'important' => false,
        ];

        while (true) {
            $savedPosition = $this->stream->getPosition();

            $this->stream->skipWhitespace();

            if (! $this->stream->consume(TokenType::EXCLAMATION)) {
                $this->stream->setPosition($savedPosition);

                break;
            }

            $this->stream->skipWhitespace();

            if (! $this->stream->is(TokenType::IDENTIFIER)) {
                $this->stream->setPosition($savedPosition);

                break;
            }

            $name = strtolower($this->stream->current()->value);

            $this->stream->advance();

            if ($name === 'default') {
                $modifiers['default'] = true;

                continue;
            }

            if ($name === 'global') {
                $modifiers['global'] = true;

                continue;
            }

            if ($name === 'important') {
                $modifiers['important'] = true;
            }
        }

        return $modifiers;
    }

    public function parseCustomPropertyValue(): string
    {
        $source = $this->stream->getSource();
        $start  = $this->stream->current()->start;

        $parenDepth         = 0;
        $bracketDepth       = 0;
        $braceDepth         = 0;
        $interpolationDepth = 0;
        $stop               = null;

        while (! $this->stream->isEof()) {
            $token = $this->stream->current();

            if (
                $token->type === TokenType::HASH
                && $this->stream->peek()->type === TokenType::LBRACE
            ) {
                $interpolationDepth++;

                $this->stream->advance(2);

                continue;
            }

            if ($interpolationDepth > 0 && $token->type === TokenType::RBRACE) {
                $interpolationDepth--;

                $this->stream->advance();

                continue;
            }

            if ($interpolationDepth === 0) {
                if ($token->type === TokenType::LPAREN) {
                    $parenDepth++;
                } elseif ($token->type === TokenType::RPAREN) {
                    $parenDepth = max(0, $parenDepth - 1);
                } elseif ($token->type === TokenType::LBRACKET) {
                    $bracketDepth++;
                } elseif ($token->type === TokenType::RBRACKET) {
                    $bracketDepth = max(0, $bracketDepth - 1);
                } elseif ($token->type === TokenType::LBRACE) {
                    $braceDepth++;
                } elseif ($token->type === TokenType::RBRACE) {
                    if ($braceDepth === 0) {
                        $stop = $token;

                        break;
                    }

                    $braceDepth--;
                } elseif ($token->type === TokenType::SEMICOLON
                    && $parenDepth === 0
                    && $bracketDepth === 0
                    && $braceDepth === 0
                ) {
                    $stop = $token;

                    break;
                }
            }

            $this->stream->advance();
        }

        if ($stop === null) {
            $raw = substr($source, $start);
        } else {
            $raw = substr($source, $start, $stop->start - $start);
        }

        $atEnd = $stop === null
            || ($stop->type === TokenType::SEMICOLON && substr(
                $source,
                $stop->start,
                1,
            ) !== ';');

        return $this->normalizeCustomPropertyRaw($raw, $atEnd);
    }

    public function consumeIdentifier(): string
    {
        if (! $this->stream->is(TokenType::IDENTIFIER)) {
            return '';
        }

        $token = $this->stream->current();

        $this->stream->advance();

        return $token->value;
    }

    public function parseCommaSeparatedValue(): ?AstNode
    {
        return $this->parseValueUntil([TokenType::COMMA, TokenType::RPAREN]);
    }

    private function decodeEscapedUnit(string $unit): string
    {
        if (! str_contains($unit, '\\')) {
            return $unit;
        }

        $length = strlen($unit);
        $result = '';

        for ($i = 0; $i < $length;) {
            $char = $unit[$i];

            if ($char !== '\\') {
                $result .= $char;

                $i++;

                continue;
            }

            if ($i + 1 >= $length) {
                $result .= '\\';

                break;
            }

            $next = $unit[$i + 1];

            if ($next < "\x80" && ctype_xdigit($next)) {
                $hex      = '';
                $position = $i + 1;

                while (
                    $position < $length
                    && strlen($hex) < 6
                    && $unit[$position] < "\x80"
                    && ctype_xdigit($unit[$position])
                ) {
                    $hex .= $unit[$position];

                    $position++;
                }

                if ($position < $length && $unit[$position] < "\x80" && ctype_space(
                    $unit[$position],
                )) {
                    $position++;
                }

                $codePoint = (int) hexdec($hex);

                if ($codePoint === 0x25) {
                    $result .= '\%';
                } elseif ($codePoint < 0x20 || $codePoint === 0x7F) {
                    $result .= '\\' . strtolower(dechex($codePoint)) . ' ';
                } else {
                    $result .= StringEscapeDecoder::codePointToUtf8($codePoint);
                }

                $i = $position;

                continue;
            }

            $width   = $this->utf8WidthAt($unit, $i + 1);
            $result .= $next === '%' ? '\%' : substr($unit, $i + 1, $width);

            $i += 1 + $width;
        }

        return $result;
    }

    private function utf8WidthAt(string $value, int $position): int
    {
        $byte = ord($value[$position]);

        $width = match (true) {
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC2 => 2,
            default       => 1,
        };

        return min($width, strlen($value) - $position);
    }

    /**
     * @param array<int, TokenType> $stopTokens
     */
    private function parseValueOrEmptyList(array $stopTokens): AstNode
    {
        return $this->parseValueUntil($stopTokens) ?? new ListNode([], 'comma');
    }

    private function normalizeCustomPropertyRaw(string $value, bool $atEnd): string
    {
        $result = '';
        $length = strlen($value);
        $index  = 0;

        while ($index < $length) {
            $char = $value[$index];

            if (in_array(
                $char,
                [' ', "\t", "\r", "\n"],
                true,
            )) {
                $runEnd = $index + 1;

                while (
                    $runEnd < $length
                    && in_array(
                        $value[$runEnd],
                        [' ', "\t", "\r", "\n"],
                        true,
                    )
                ) {
                    $runEnd++;
                }

                $run = substr($value, $index, $runEnd - $index);

                if ($runEnd === $length) {
                    $result .= $run;

                    break;
                }

                if (strpbrk($run, "\r\n") === false) {
                    $result .= ' ';
                } else {
                    $lastNewline = max((int) strrpos($run, "\n"), (int) strrpos($run, "\r"));

                    $result .= "\n" . substr($run, $lastNewline + 1);
                }

                $index = $runEnd;

                continue;
            }

            $result .= $char;

            $index++;
        }

        return $this->collapseCustomPropertyTrailingWhitespace($result, $atEnd);
    }

    private function collapseCustomPropertyTrailingWhitespace(
        string $value,
        bool $atEnd,
    ): string {
        $length = strlen($value);
        $end    = $length;

        while ($end > 0 && in_array(
            $value[$end - 1],
            [' ', "\t", "\r", "\n"],
            true,
        )) {
            $end--;
        }

        if ($end === $length) {
            return $value;
        }

        $content  = substr($value, 0, $end);
        $lastLine = strrpos($content, "\n");
        $lastLine = $lastLine === false ? $content : substr($content, $lastLine + 1);

        if (str_contains($lastLine, '//')) {
            return $content;
        }

        if ($atEnd) {
            return $content;
        }

        $trailing = substr($value, $end);

        if (strpbrk($trailing, "\r\n") !== false) {
            return $content . ' ';
        }

        if (strlen($trailing) === 1) {
            return $content . $trailing;
        }

        return $content . ' ';
    }

    private function parseParenthesizedEntry(): ?AstNode
    {
        return $this->parseValueUntil([TokenType::COLON, TokenType::COMMA, TokenType::RPAREN]);
    }

    private function parseParenthesizedMapValue(): AstNode
    {
        return $this->parseCommaSeparatedValue() ?? new StringNode('');
    }

    private function parseCommaSeparatedValueOrEmptyList(): AstNode
    {
        return $this->parseValueOrEmptyList([TokenType::COMMA, TokenType::RPAREN]);
    }

    private function consumeArgumentSeparator(): void
    {
        $this->stream->skipWhitespace();
        $this->stream->consume(TokenType::COMMA);
    }

    /**
     * @param array<int, array<int, AstNode>> $groups
     */
    private function buildListFromGroups(array $groups): ?AstNode
    {
        if ($groups === []) {
            return null;
        }

        if (count($groups) === 1) {
            $singleGroup = $groups[0];

            if (count($singleGroup) === 1) {
                return $singleGroup[0];
            }

            return new ListNode($singleGroup, 'space');
        }

        $resultItems = [];

        foreach ($groups as $group) {
            $resultItems[] = count($group) === 1
                ? $group[0]
                : new ListNode($group, 'space');
        }

        return new ListNode($resultItems, 'comma');
    }

    /**
     * @param array<int, array<int, AstNode>> $groups
     * @param array{message: string, line: int, column: int, offset: int}|null $deprecatedExpression
     */
    private function wrapDeprecatedExpression(
        array $groups,
        ?array $deprecatedExpression,
    ): ?AstNode {
        $result = $this->buildListFromGroups($groups);

        if ($deprecatedExpression === null || ! $result instanceof AstNode) {
            return $result;
        }

        return $this->stream->record(
            new DeprecatedExpressionNode(
                $result,
                $deprecatedExpression['message'],
                $deprecatedExpression['line'],
                $deprecatedExpression['column'],
            ),
            $deprecatedExpression['offset'],
        );
    }

    private function tryParseModuleVariable(): ?VariableReferenceNode
    {
        if (! $this->stream->is(TokenType::IDENTIFIER)) {
            return null;
        }

        $savedPos   = $this->stream->getPosition();
        $identifier = $this->consumeIdentifier();

        $this->stream->skipWhitespace();

        if (! $this->stream->is(TokenType::DOT)) {
            $this->stream->setPosition($savedPos);

            return null;
        }

        $this->stream->advance();
        $this->stream->skipWhitespace();

        if (! $this->stream->consume(TokenType::DOLLAR)) {
            $this->stream->setPosition($savedPos);

            return null;
        }

        $this->stream->skipWhitespace();

        if (! $this->stream->is(TokenType::IDENTIFIER)) {
            $this->stream->setPosition($savedPos);

            return null;
        }

        $varName = $this->consumeIdentifier();

        return new VariableReferenceNode($identifier . '.' . $varName);
    }

    private function tryParseInterpolatedIdentifierString(): ?StringNode
    {
        $currentType = $this->stream->current()->type;

        if ($currentType === TokenType::HASH) {
            if ($this->stream->peek()->type !== TokenType::LBRACE) {
                return null;
            }
        } elseif (
            $currentType === TokenType::IDENTIFIER
            || $currentType === TokenType::MINUS
            || $currentType === TokenType::CSS_VARIABLE
        ) {
            $nextType = $this->stream->peek()->type;

            if (
                ! in_array(
                    $nextType,
                    [
                        TokenType::HASH,
                        TokenType::IDENTIFIER,
                        TokenType::MINUS,
                        TokenType::CSS_VARIABLE,
                    ],
                    true,
                )
            ) {
                return null;
            }
        } else {
            return null;
        }

        $savedPosition    = $this->stream->getPosition();
        $result           = '';
        $sawInterpolation = false;
        $consumedAny      = false;

        while (! $this->stream->isEof()) {
            $token = $this->stream->current();

            if ($token->type === TokenType::IDENTIFIER || $token->type === TokenType::MINUS) {
                $result .= $token->value;

                $consumedAny = true;

                $this->stream->advance();

                continue;
            }

            if ($token->type === TokenType::CSS_VARIABLE) {
                $result .= $token->value;

                $consumedAny = true;

                $this->stream->advance();

                continue;
            }

            if (
                $token->type === TokenType::HASH
                && $this->stream->peek()->type === TokenType::LBRACE
            ) {
                $result .= $this->parseHashInterpolationString()->value;

                $sawInterpolation = true;
                $consumedAny      = true;

                continue;
            }

            if (
                $token->type === TokenType::NUMBER
                && $sawInterpolation
                && ! str_starts_with($token->value, '+')
            ) {
                $result .= $token->value;

                $consumedAny = true;

                $this->stream->advance();

                continue;
            }

            break;
        }

        if ($consumedAny && $sawInterpolation) {
            return new StringNode($result);
        }

        $this->stream->setPosition($savedPosition);

        return null;
    }

    private function parseHashInterpolationString(): StringNode
    {
        $this->stream->consume(TokenType::HASH);
        $this->stream->consume(TokenType::LBRACE);

        $inner = '';
        $depth = 1;

        while (! $this->stream->isEof()) {
            $token = $this->stream->current();

            if ($token->type === TokenType::LBRACE) {
                $depth++;

                $inner .= '{';

                $this->stream->advance();

                continue;
            }

            if ($token->type === TokenType::RBRACE) {
                $depth--;

                if ($depth === 0) {
                    $this->stream->advance();

                    break;
                }

                $inner .= '}';

                $this->stream->advance();

                continue;
            }

            TokenStreamHelper::appendTokenToBuffer($inner, $token, true);

            $this->stream->advance();
        }

        return new StringNode('#{' . trim($inner) . '}');
    }

    private function readNumericPrefixLength(string $value): int
    {
        $length = strlen($value);

        if ($length === 0) {
            return 0;
        }

        $i = 0;

        if ($value[$i] === '+' || $value[$i] === '-') {
            $i++;
        }

        while ($i < $length && ctype_digit($value[$i])) {
            $i++;
        }

        if ($i < $length && $value[$i] === '.') {
            $i++;

            while ($i < $length && ctype_digit($value[$i])) {
                $i++;
            }
        }

        if ($i < $length && ($value[$i] === 'e' || $value[$i] === 'E')) {
            $next     = $value[$i + 1] ?? '';
            $nextNext = $value[$i + 2] ?? '';

            if (
                ctype_digit($next)
                || (
                    (
                        $next === '+'
                        || $next === '-'
                    )
                    && ctype_digit($nextNext)
                )
            ) {
                $i++;

                if ($i < $length && ($value[$i] === '+' || $value[$i] === '-')) {
                    $i++;
                }

                while ($i < $length && ctype_digit($value[$i])) {
                    $i++;
                }
            }
        }

        return $i;
    }
}
