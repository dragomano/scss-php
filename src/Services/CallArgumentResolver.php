<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;

use function array_merge;
use function str_ends_with;
use function str_starts_with;
use function trim;

final readonly class CallArgumentResolver
{
    public function __construct(
        private ExpressionParserInterface $parser,
        private CssArgumentEvaluator $cssArgument,
        private AstValueEvaluatorInterface $valueEvaluator,
    ) {}

    /**
     * @return array<int, AstNode>
     */
    public function parseContentCallArguments(string $prelude): array
    {
        $prelude = trim($prelude);

        if ($prelude === '' || ! str_starts_with($prelude, '(') || ! str_ends_with($prelude, ')')) {
            return [];
        }

        $node = $this->parser->parseInlineExpression("__content__$prelude");

        if ($node instanceof FunctionNode && $node->name === '__content__') {
            return $node->arguments;
        }

        return [];
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    public function resolveCallArguments(array $arguments, Environment $env): ResolvedCallArguments
    {
        $positional  = [];
        $spread      = [];
        $named       = [];
        $separator   = 'comma';
        $spreadCount = 0;

        foreach ($arguments as $argument) {
            if ($argument instanceof SpreadArgumentNode) {
                $spreadValue = $this->valueEvaluator->evaluate($argument->value, $env);

                $spreadCount++;

                if ($spreadCount === 1 && $spreadValue instanceof ListNode) {
                    $separator = $spreadValue->separator;
                }

                $expanded = $this->cssArgument->expandSpreadValue($spreadValue);

                foreach ($expanded as $spreadArgument) {
                    if ($spreadArgument instanceof NamedArgumentNode) {
                        $named[$spreadArgument->name] = $this->valueEvaluator->evaluate($spreadArgument->value, $env);

                        continue;
                    }

                    $spread[] = $this->valueEvaluator->evaluate($spreadArgument, $env);
                }

                continue;
            }

            if ($argument instanceof NamedArgumentNode) {
                $named[$argument->name] = $this->valueEvaluator->evaluate($argument->value, $env);

                continue;
            }

            $positional[] = $this->valueEvaluator->evaluate($argument, $env);
        }

        if ($spreadCount !== 1) {
            $separator = 'comma';
        }

        return new ResolvedCallArguments(array_merge($positional, $spread), $named, $separator);
    }

    /**
     * @param array<int, AstNode> $arguments
     * @return array<int, AstNode>
     */
    public function expandCallArguments(array $arguments, Environment $env, bool $skipConcatenation = false): array
    {
        return $this->cssArgument->expandCallArguments($arguments, $env, $skipConcatenation);
    }

    /**
     * @param array<int, AstNode> $arguments
     * @return array<int, AstNode>
     */
    public function expandCssCallArguments(array $arguments, Environment $env, bool $skipConcatenation = false): array
    {
        return $this->cssArgument->expandCssCallArguments($arguments, $env, $skipConcatenation);
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    public function canReuseCallArgumentsForCss(array $arguments): bool
    {
        return $this->cssArgument->canReuseCallArgumentsForCss($arguments);
    }
}
