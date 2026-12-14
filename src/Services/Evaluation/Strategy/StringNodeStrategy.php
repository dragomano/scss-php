<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\ParentSelectorValue;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Override;

use function str_contains;
use function str_starts_with;
use function strlen;

final readonly class StringNodeStrategy implements EvaluationStrategyInterface
{
    public function __construct(private Interpolation $interpolation) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof StringNode;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var StringNode $node */
        if (! $node->quoted && $node->value === '&') {
            return ParentSelectorValue::fromSelector(
                $env->getCurrentScope()->ruleExecutionState()->parentSelector(),
            );
        }

        if (! str_contains($node->value, '#{')) {
            return ! $node->quoted && $node->isSlashOperator && $node->value === '/'
                ? new SassSlashOperator()
                : new SassString($node->value, $node->quoted, $node->isSpecialString);
        }

        if (! $node->quoted && $this->isPureInterpolation($node->value)) {
            return new SassString(
                $this->interpolation->replaceInterpolations(
                    $node->value,
                    $env,
                    false,
                    $node,
                ),
                false,
                isSpecialString: true,
            );
        }

        return new SassString(
            $this->interpolation->replaceInterpolations(
                $node->value,
                $env,
                $node->quoted,
                $node,
            ),
            $node->quoted,
        );
    }

    private function isPureInterpolation(string $value): bool
    {
        if (! str_starts_with($value, '#{')) {
            return false;
        }

        return StringEscapeDecoder::skipInterpolation($value, 1) === strlen($value);
    }
}
