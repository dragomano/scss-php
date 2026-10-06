<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Builtins\Color\Conversion\HexColorConverter;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashOperatorCompactor;
use Bugo\SCSS\Values\ValueFactory;

use function array_values;
use function count;
use function implode;
use function in_array;
use function is_finite;
use function is_int;
use function str_repeat;
use function strlen;
use function strtolower;
use function trim;

final readonly class AstValueFormatter implements AstValueFormatterInterface
{
    private HexColorConverter $hexColorConverter;

    private AstToSassValueConverterInterface $sassValueConverter;

    public function __construct(
        private ValueFactory $valueFactory,
        private Serializer $colorSerializer,
        private Style $style,
        private AstValueEvaluatorInterface $evaluation,
        private VariableResolver $variables,
    ) {
        $this->hexColorConverter  = new HexColorConverter();
        $this->sassValueConverter = new AstToSassValueConverter($valueFactory, $this);
    }

    public function format(AstNode $node, Environment $env): string
    {
        if ($node instanceof VariableReferenceNode) {
            $valueNode = $this->variables->resolve($node->name, $env);

            return $this->format($this->evaluation->evaluate($valueNode, $env), $env);
        }

        if ($node instanceof BooleanNode) {
            return (string) $node;
        }

        if ($node instanceof NullNode) {
            return '';
        }

        if ($node instanceof NumberNode || $node instanceof ColorNode || $node instanceof FunctionReference) {
            return $this->valueFactory->fromAst($node)->toCss();
        }

        if ($node instanceof StringNode) {
            if ($node->value === '&' && ! $node->isSelectorValue) {
                $selectorNode = $env->getCurrentScope()->ruleExecutionState()->parentSelector();

                if ($selectorNode !== null) {
                    return $selectorNode->value;
                }
            }

            return $this->valueFactory->fromAst($node)->toCss();
        }

        if ($node instanceof ListNode) {
            if ($this->isSlashChain($node)) {
                return $this->formatSlashChain($node, $env);
            }

            return $this->formatListValue($node->items, $node->separator, $node->bracketed, $env);
        }

        if ($node instanceof ArgumentListNode) {
            return $this->formatListValue($node->items, $node->separator, $node->bracketed, $env);
        }

        if ($node instanceof MapNode) {
            $pairs = [];

            foreach ($node->pairs as $pair) {
                $pairs[] = [
                    'key'   => $this->toSassValue($pair->key, $env),
                    'value' => $this->toSassValue($pair->value, $env),
                ];
            }

            return (string) new SassMap($pairs);
        }

        if ($node instanceof FunctionNode) {
            $node = $this->preserveHwbZeroHueUnit($node);

            if ($this->style === Style::COMPRESSED) {
                $compressedColor = $this->hexColorConverter->tryConvert($node);

                if ($compressedColor !== null) {
                    return $this->valueFactory->fromAst($compressedColor)->toCss();
                }
            }

            if (SassCalculation::isCalculationFunctionName($node->name)) {
                return $this->formatCalculationFunction($node, $env);
            }

            $formatted = $this->valueFactory->fromAst(
                $node,
                fn(AstNode $inner): string => $this->format($inner, $env),
            )->toCss();

            if (in_array($node->name, ['rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'color'], true)) {
                return $this->colorSerializer->serialize($formatted, $this->style === Style::COMPRESSED);
            }

            return $formatted;
        }

        if ($node instanceof MixinReference) {
            return $node->name;
        }

        if ($node instanceof NamedArgumentNode) {
            return '$' . $node->name . ': ' . $this->format($node->value, $env);
        }

        return '';
    }

    /**
     * @param array<int, AstNode> $items
     */
    private function formatListValue(array $items, string $separator, bool $bracketed, Environment $env, bool $compactSlash = true): string
    {
        $formattedItems = [];

        foreach ($items as $item) {
            if ($item instanceof NullNode) {
                continue;
            }

            $formatted = $this->formatListItem($item, $separator, $env);

            if ($formatted !== '') {
                $formattedItems[] = $formatted;
            }
        }

        if ($separator === 'space' && $compactSlash) {
            $formattedItems = SlashOperatorCompactor::compact($items, $formattedItems);
        }

        return (string) new SassList(array_values($formattedItems), $separator, $bracketed);
    }

    private function isSlashChain(ListNode $node): bool
    {
        $items = $node->items;
        $count = count($items);

        if ($node->separator !== 'space' || $count < 3 || $count % 2 !== 1) {
            return false;
        }

        foreach ($items as $index => $item) {
            if ($index % 2 === 0) {
                if (! $item instanceof NumberNode) {
                    return false;
                }
            } elseif (! $item instanceof StringNode || $item->value !== '/') {
                return false;
            }
        }

        return true;
    }

    private function formatSlashChain(ListNode $node, Environment $env): string
    {
        $chunks = [];

        foreach ($node->items as $index => $item) {
            if ($index % 2 === 0) {
                $chunks[] = $this->format($item, $env);
            }
        }

        return implode('/', $chunks);
    }

    private function formatCalculationFunction(FunctionNode $node, Environment $env): string
    {
        $name = strtolower($node->name);

        if ($name !== 'calc' || count($node->arguments) !== 1) {
            return $this->sassValueConverter->convert($node, $env)->toCss();
        }

        $argument = $node->arguments[0];

        if ($argument instanceof ListNode && ($this->containsGroupingMarker($argument) || $this->hasExplicitParens($argument))) {
            return (string) new SassCalculation($node->name, [
                $this->formatList($argument, $env),
            ]);
        }

        if (
            ($argument instanceof FunctionNode || $argument instanceof NumberNode)
            && $argument->parenthesized > 0
        ) {
            $inner = $this->format($argument, $env);

            return (string) new SassCalculation($node->name, [
                str_repeat('(', $argument->parenthesized) . $inner . str_repeat(')', $argument->parenthesized),
            ]);
        }

        if ($argument instanceof ListNode && $argument->parenthesized > 0 && count($argument->items) === 1) {
            $inner = $this->formatList($argument, $env);

            return (string) new SassCalculation($node->name, [
                str_repeat('(', $argument->parenthesized) . $inner . str_repeat(')', $argument->parenthesized),
            ]);
        }

        if (
            ! $argument instanceof ListNode
            && ! $argument instanceof FunctionNode
            && ! $argument instanceof NumberNode
        ) {
            $inner = $this->format($argument, $env);

            if ($this->needsCalcGroupingParens($inner)) {
                return (string) new SassCalculation($node->name, [
                    '(' . $inner . ')',
                ]);
            }

            return (string) new SassCalculation($node->name, [$inner]);
        }

        if ($argument instanceof ListNode && $this->containsNonFiniteOperand($argument)) {
            return (string) new SassCalculation($node->name, [
                $this->formatList($argument, $env),
            ]);
        }

        return $this->sassValueConverter->convert($node, $env)->toCss();
    }

    private function toSassValue(AstNode $node, Environment $env): SassValue
    {
        return $this->sassValueConverter->convert($node, $env);
    }

    private function containsGroupingMarker(ListNode $list): bool
    {
        foreach ($list->items as $argument) {
            if (
                $argument instanceof FunctionNode
                && strtolower($argument->name) === 'calc'
                && count($argument->arguments) === 1
                && $argument->arguments[0] instanceof ListNode
            ) {
                return true;
            }
        }

        return false;
    }

    private function hasExplicitParens(ListNode $list): bool
    {
        foreach ($list->items as $item) {
            if ($item instanceof ListNode && $item->parenthesized) {
                return true;
            }

            if (($item instanceof FunctionNode || $item instanceof NumberNode) && $item->parenthesized > 0) {
                return true;
            }
        }

        return false;
    }

    private function needsCalcGroupingParens(string $value): bool
    {
        $len = strlen($value);

        for ($i = 0; $i < $len; $i++) {
            $ch = $value[$i];

            if (
                $ch === ' '
                || $ch === "\t"
                || $ch === "\n"
                || $ch === "\r"
                || $ch === '+'
                || $ch === '-'
                || $ch === '*'
                || $ch === '/'
            ) {
                return true;
            }
        }

        return false;
    }

    private function formatList(ListNode $list, Environment $env): string
    {
        $items = [];

        foreach ($list->items as $index => $item) {
            if (
                $item instanceof FunctionNode
                && strtolower($item->name) === 'calc'
                && count($item->arguments) === 1
                && $item->arguments[0] instanceof ListNode
            ) {
                $items[] = '(' . $this->formatList($item->arguments[0], $env) . ')';

                continue;
            }

            if ($item instanceof ListNode && $item->parenthesized) {
                if ($this->shouldStripParensInOperatorContext($list, $index, $item)) {
                    $items[] = $this->formatListValue($item->items, $item->separator, false, $env, false);
                } else {
                    $items[] = str_repeat('(', $item->parenthesized)
                        . $this->formatListValue($item->items, $item->separator, false, $env, false)
                        . str_repeat(')', $item->parenthesized);
                }

                continue;
            }

            if (($item instanceof FunctionNode || $item instanceof NumberNode) && $item->parenthesized > 0) {
                $inner   = $this->formatCalcOperand($item, $env);
                $items[] = str_repeat('(', $item->parenthesized) . $inner . str_repeat(')', $item->parenthesized);

                continue;
            }

            $nonFinite = $this->formatNonFiniteOperand($item);

            if ($nonFinite !== null) {
                $items[] = $nonFinite;

                continue;
            }

            $items[] = $this->formatListItem($item, $list->separator, $env);
        }

        return (string) new SassList($items, $list->separator, $list->bracketed);
    }

    private function formatCalcOperand(AstNode $item, Environment $env): string
    {
        return $this->formatNonFiniteOperand($item) ?? $this->format($item, $env);
    }

    private function formatNonFiniteOperand(AstNode $item): ?string
    {
        if (! $item instanceof NumberNode || is_int($item->value) || is_finite($item->value)) {
            return null;
        }

        return (new SassNumber($item->value, $item->unit))->toCalcOperandCss();
    }

    private function containsNonFiniteOperand(ListNode $list): bool
    {
        foreach ($list->items as $item) {
            if ($this->formatNonFiniteOperand($item) !== null) {
                return true;
            }
        }

        return false;
    }

    private function extractLeadingOperatorContext(ListNode $list): ?string
    {
        if (count($list->items) < 2) {
            return null;
        }

        $first = $list->items[1];

        return ($first instanceof StringNode) ? $first->value : null;
    }

    private function shouldStripParensInOperatorContext(ListNode $list, int $index, ListNode $inner): bool
    {
        $innerOperator = $this->extractLeadingOperatorContext($inner);
        $outerOperator = $this->extractOperatorAdjacentToIndex($list, $index);

        if ($innerOperator === null) {
            return false;
        }

        if ($outerOperator === '/') {
            return false;
        }

        $innerPrecedence = $this->operatorPrecedence($innerOperator);
        $outerPrecedence = $outerOperator !== null ? $this->operatorPrecedence($outerOperator) : 0;

        if ($innerPrecedence > $outerPrecedence) {
            return true;
        }

        if ($innerPrecedence === $outerPrecedence && in_array($outerOperator, ['+', '*'], true)) {
            return true;
        }

        return false;
    }

    private function extractOperatorAdjacentToIndex(ListNode $list, int $index): ?string
    {
        $items = $list->items;
        $count = count($items);

        if ($index + 1 < $count) {
            $candidate = $items[$index + 1];

            if ($candidate instanceof StringNode && in_array($candidate->value, ['+', '-', '*', '/'], true)) {
                return $candidate->value;
            }
        }

        if ($index - 1 >= 0) {
            $candidate = $items[$index - 1];

            if ($candidate instanceof StringNode && in_array($candidate->value, ['+', '-', '*', '/'], true)) {
                return $candidate->value;
            }
        }

        return null;
    }

    private function operatorPrecedence(string $operator): int
    {
        return match ($operator) {
            '+', '-' => 1,
            '*', '/' => 2,
            default  => 0,
        };
    }

    private function formatListItem(AstNode $item, string $parentSeparator, Environment $env): string
    {
        if ($item instanceof ListNode && $item->bracketed) {
            if ($item->items === []) {
                return '[]';
            }

            return '[' . $this->formatListValue($item->items, $item->separator, false, $env) . ']';
        }

        if (($item instanceof ListNode && $item->items === [])
            || ($item instanceof MapNode && $item->isEmptyList)
        ) {
            return '';
        }

        if ($item instanceof ListNode && $this->isSlashChain($item)) {
            return $this->formatSlashChain($item, $env);
        }

        if ($parentSeparator === 'space' && $item instanceof ListNode) {
            return $this->formatListValue($item->items, $item->separator, false, $env);
        }

        return $this->format($item, $env);
    }

    private function preserveHwbZeroHueUnit(FunctionNode $node): FunctionNode
    {
        if (strtolower($node->name) !== 'hwb' || count($node->arguments) !== 1) {
            return $node;
        }

        $argument = $node->arguments[0];

        if (! $argument instanceof ListNode || ! isset($argument->items[0])) {
            return $node;
        }

        $hue = $argument->items[0];

        if (! $hue instanceof NumberNode || $hue->unit !== null || $hue->value != 0) {
            return $node;
        }

        $hasMissingChannel = false;

        foreach ($argument->items as $item) {
            if ($item instanceof StringNode && strtolower(trim($item->value)) === 'none') {
                $hasMissingChannel = true;

                break;
            }
        }

        if (! $hasMissingChannel) {
            return $node;
        }

        $items    = $argument->items;
        $items[0] = new NumberNode(0, 'deg');

        return $node->withArguments([new ListNode($items, $argument->separator, $argument->bracketed)]);
    }

}
