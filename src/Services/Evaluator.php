<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\SassException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SlashList;

use function count;
use function in_array;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strtolower;

final readonly class Evaluator implements AstValueEvaluatorInterface, ValueEvaluatorInterface
{
    public function __construct(
        private CompilerOptions $options,
        private ExpressionParserInterface $parser,
        private Selector $selector,
        private Text $text,
        private Condition $condition,
        private ArithmeticEvaluator $arithmetic,
        private AstValueEvaluatorInterface $slashDivision,
        private UserFunctionExecutor $userFunction,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private EachLoopBinderInterface $eachLoopBinder,
        private CallArgumentResolver $callArguments,
        private ValueEvaluatorInterface $registry,
        private AstValueFormatterInterface $valueFormatter,
    ) {}

    public function interpolateText(string $text, Environment $env): string
    {
        return $this->text->interpolateText($text, $env);
    }

    public function evaluateValue(AstNode $node, Environment $env, ?EvaluationOptions $options = null): AstNode
    {
        return $this->registry->evaluate(
            $node,
            $env,
            $options ?? EvaluationOptions::default(),
        );
    }

    public function evaluate(AstNode $node, Environment $env, ?EvaluationOptions $options = null): AstNode
    {
        return $this->evaluateValue($node, $env, options: $options);
    }

    public function evaluateDeclarationValue(AstNode $value, string $property, Environment $env): AstNode
    {
        if ($this->shouldUseCompactSlashSpacing($property)) {
            return $this->evaluateValue($value, $env);
        }

        if ($value instanceof ListNode
            && $value->separator === '/'
            && count($value->items) === 3
        ) {
            return $this->slashDivision->evaluate($value, $env);
        }

        if ($value instanceof ListNode
            && $value->separator === 'space'
            && $this->isMultiSlashChain($value)
            && ($value->parenthesized > 0 || $this->containsVariableReference($value->items))
        ) {
            $evaluatedChain = $this->evaluateMultiSlashChain($value, $env);

            if ($evaluatedChain instanceof NumberNode) {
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
            if ($item instanceof ListNode && $item->separator === 'space' && SlashList::containsToken($item)) {
                return $this->slashDivision->evaluate($value, $env);
            }
        }

        return $this->evaluateValue($value, $env);
    }

    public function shouldUseCompactSlashSpacing(string $property): bool
    {
        $lower = strtolower($property);

        return $lower === 'aspect-ratio' || $lower === 'font';
    }

    public function isSassNullValue(AstNode $value): bool
    {
        return $value instanceof NullNode;
    }

    public function applyVariableDeclaration(AstNode $node, Environment $env): bool
    {
        return $this->variableDeclarationApplier->apply($node, $env);
    }

    public function evaluateFunctionCondition(string $condition, Environment $env, ?int $line = null): bool
    {
        return $this->condition->evaluate($condition, $env, $line);
    }

    /**
     * @return array<int, AstNode>
     */
    public function eachIterableItems(AstNode $value): array
    {
        return $this->eachLoopBinder->items($value);
    }

    /**
     * @param array<int, string> $variables
     */
    public function assignEachVariables(array $variables, AstNode $item, Environment $env): void
    {
        $this->eachLoopBinder->assign($variables, $item, $env);
    }

    public function shouldCompressNamedColorForProperty(string $property): bool
    {
        return $this->options->style === Style::COMPRESSED
            && ! str_starts_with($property, '--');
    }

    public function tryEvaluateFormattedDeclarationExpression(
        string $property,
        AstNode $value,
        Environment $env,
        ?string &$formattedValue = null,
    ): ?AstNode {
        if ($value instanceof FunctionNode && strtolower($value->name) === 'calc') {
            return null;
        }

        if ($value instanceof FunctionNode && in_array(strtolower($value->name), [
            'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'color', 'lab', 'lch', 'oklab', 'oklch',
        ], true)) {
            return null;
        }

        if ($this->shouldUseCompactSlashSpacing($property)) {
            return null;
        }

        $formattedValue = $this->valueFormatter->format($value, $env);

        if (! str_contains($formattedValue, '(') || ! str_contains($formattedValue, '/')) {
            return null;
        }

        if (str_contains($formattedValue, 'url(')) {
            return null;
        }

        try {
            $valueNode = $this->parser->parseInlineExpression($formattedValue);

            if ($valueNode instanceof StringNode && $valueNode->value === $formattedValue) {
                return null;
            }

            $evaluatedValue = $this->evaluateValue($valueNode, $env);

            return $evaluatedValue !== $value ? $evaluatedValue : null;
        } catch (SassException|SassArgumentException) {
            // Reparsing the formatted value failed (e.g. invalid slash expression).
            // Return null to signal "no rewrite needed" — the caller keeps the original value.
            return null;
        }
    }

    public function normalizeDeclarationSlashSpacing(string $property, string $value): string
    {
        if (! $this->shouldUseCompactSlashSpacing($property)) {
            return $value;
        }

        return str_replace(' / ', '/', $value);
    }

    /**
     * @return array<int, AstNode>
     */
    public function parseContentCallArguments(string $prelude): array
    {
        return $this->callArguments->parseContentCallArguments($prelude);
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    public function resolveCallArguments(array $arguments, Environment $env): ResolvedCallArguments
    {
        return $this->callArguments->resolveCallArguments($arguments, $env);
    }

    /**
     * @param array<int, ArgumentNode> $parameters
     * @param array<int, AstNode> $resolvedPositional
     * @param array<string, AstNode> $resolvedNamed
     */
    public function bindParametersToCurrentScope(
        array $parameters,
        array $resolvedPositional,
        array $resolvedNamed,
        Scope $scope,
        Environment $env,
        string $restSeparator = 'comma',
    ): void {
        $this->userFunction->bindParametersToCurrentScope(
            $parameters,
            $resolvedPositional,
            $resolvedNamed,
            $scope,
            $env,
            $restSeparator,
        );
    }

    /**
     * @param array<int, AstNode> $arguments
     * @return array<int, AstNode>
     */
    public function expandCallArguments(array $arguments, Environment $env): array
    {
        return $this->callArguments->expandCallArguments($arguments, $env);
    }

    public function isBubblingAtRuleNode(AstNode $node): bool
    {
        return $this->selector->isBubblingAtRuleNode($node);
    }

    public function normalizeBubblingNodeForSelector(StatementNode $node, string $selector): StatementNode
    {
        return $this->selector->normalizeBubblingNodeForSelector($node, $selector);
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
                if (! $item instanceof NumberNode && ! $item instanceof VariableReferenceNode) {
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

    private function evaluateMultiSlashChain(ListNode $value, Environment $env): ?AstNode
    {
        $operands = [];

        foreach ($value->items as $index => $item) {
            if ($index % 2 === 0) {
                $operand = $this->evaluateValue($item, $env);

                if (! $operand instanceof NumberNode) {
                    return null;
                }

                $operands[] = $operand;
            }
        }

        $result = $operands[0];

        for ($i = 1, $count = count($operands); $i < $count; $i++) {
            $result = $this->arithmetic->applyDivision($result, $operands[$i]);
        }

        return $result;
    }
}
