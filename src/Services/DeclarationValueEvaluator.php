<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashList;

use function count;
use function str_replace;
use function str_starts_with;
use function strtolower;

final readonly class DeclarationValueEvaluator
{
    public function __construct(
        private Style $style,
        private AstValueEvaluatorInterface $evaluation,
        private AstValueEvaluatorInterface $slashDivision,
        private bool $compressNamedColors = true,
    ) {}

    public function evaluateDeclarationValue(
        AstNode $value,
        string $property,
        Environment $env,
    ): SassValue {
        if ($this->shouldUseCompactSlashSpacing($property)) {
            return $this->evaluation->evaluate($value, $env);
        }

        if ($value instanceof ListNode
            && $value->separator === '/'
            && count($value->items) === 3
        ) {
            return $this->slashDivision->evaluate($value, $env);
        }

        if (
            $value instanceof ListNode
            && $value->separator === 'space'
            && $this->isMultiSlashChain($value)
            && (
                $value->parenthesized > 0
                || $this->containsVariableReference($value->items)
            )
        ) {
            $evaluatedChain = $this->evaluateMultiSlashChain($value, $env);

            if ($evaluatedChain !== null) {
                return $evaluatedChain;
            }
        }

        if ($value instanceof ListNode
            && $value->separator === 'space'
            && $this->isSlashDivisionCandidate($value)
        ) {
            return $this->slashDivision->evaluate($value, $env);
        }

        $items = $value instanceof ListNode ? $value->items : [$value];

        foreach ($items as $item) {
            if ($item instanceof ListNode && SlashList::containsToken($item)) {
                return $this->slashDivision->evaluate($value, $env);
            }
        }

        return $this->evaluation->evaluate($value, $env);
    }

    public function shouldUseCompactSlashSpacing(string $property): bool
    {
        $lower = strtolower($property);

        return $lower === 'aspect-ratio' || $lower === 'font';
    }

    public function shouldCompressNamedColorForProperty(string $property): bool
    {
        return $this->compressNamedColors && $this->style === Style::COMPRESSED
            && ! str_starts_with($property, '--');
    }

    public function normalizeDeclarationSlashSpacing(string $property, string $value): string
    {
        if (! $this->shouldUseCompactSlashSpacing($property)) {
            return $value;
        }

        return str_replace(' / ', '/', $value);
    }

    private function isSlashDivisionCandidate(ListNode $value): bool
    {
        if (count($value->items) !== 3) {
            return false;
        }

        [$first, $mid, $last] = $value->items;

        if (! ($mid instanceof StringNode && $mid->value === '/')) {
            return false;
        }

        if ($first instanceof FunctionNode && strtolower($first->name) === 'calc') {
            return false;
        }

        if ($last instanceof FunctionNode && strtolower($last->name) === 'calc') {
            return false;
        }

        $firstLiteral = $first instanceof NumberNode && $first->isLiteral;
        $lastLiteral  = $last instanceof NumberNode && $last->isLiteral;

        return ! ($firstLiteral && $lastLiteral);
    }

    private function isMultiSlashChain(ListNode $value): bool
    {
        $items = $value->items;
        $count = count($items);

        if ($count < 5 || $count % 2 !== 1) {
            return false;
        }

        foreach ($items as $index => $item) {
            if ($index % 2 === 0) {
                if (
                    ! $item instanceof NumberNode
                    && ! $item instanceof VariableReferenceNode
                ) {
                    return false;
                }
            } elseif (! $item instanceof StringNode || $item->value !== '/') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, AstNode> $items
     */
    private function containsVariableReference(array $items): bool
    {
        foreach ($items as $item) {
            if ($item instanceof VariableReferenceNode) {
                return true;
            }
        }

        return false;
    }

    private function evaluateMultiSlashChain(ListNode $value, Environment $env): ?SassNumber
    {
        $operands = [];

        foreach ($value->items as $index => $item) {
            if ($index % 2 === 0) {
                $operand = $this->evaluation->evaluate($item, $env);

                if (! $operand instanceof SassNumber) {
                    return null;
                }

                $operands[] = $operand;
            }
        }

        $result = $operands[0];

        for ($i = 1, $count = count($operands); $i < $count; $i++) {
            $result = NumberArithmetic::applyOperator(
                $result,
                '/',
                $operands[$i],
                isLiteral: false,
            );
        }

        return $result;
    }
}
