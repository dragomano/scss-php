<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers\Rule;

use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Override;

use function array_pop;
use function ctype_digit;
use function implode;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trim;

final readonly class SelectorResolutionStep implements CompilationStepInterface
{
    public function __construct(
        private Interpolation $interpolation,
        private Selector $selector,
        private Render $render,
        private DiagnosticService $diagnostics,
    ) {}

    #[Override]
    public function execute(RuleCompilationContext $ruleCtx): ?string
    {
        $node  = $ruleCtx->node;
        $env   = $ruleCtx->outerCtx->env;
        $scope = $env->getCurrentScope();

        $protectedNthIndices = $this->selector->findFullyInterpolatedNthIndices(
            $node->selector,
        );

        $selector = str_contains($node->selector, '#{')
            ? $this->interpolation->interpolateText($node->selector, $env, $node)
            : $node->selector;
        $selector = $this->selector->normalizeNthArguments($selector, $protectedNthIndices);
        $selector = $this->selector->normalizeSelectorAttributes($selector);
        $selector = $this->selector->normalizePseudoArguments($selector);
        $selector = $this->selector->canonicalizeSelectorEscapes($selector);

        $diagnosticSelector = $selector;
        $selector           = $this->selector->normalizeAdjacentSelectorCompounds($selector);

        $ruleCtx->parentSelector = $selector;

        $isCssFunctionPrelude = str_starts_with(strtolower(trim($selector)), '@function ');

        if ($isCssFunctionPrelude) {
            $ruleCtx->selector       = $selector;
            $ruleCtx->omitOwnRuleOutput = false;
        } else {
            $insideKeyframes = $scope->ruleExecutionState()->isInsideKeyframes();

            // Normalize scientific notation in keyframe selectors (13E+1% → 13e+1%)
            if ($insideKeyframes) {
                $selector = $this->normalizeScientificNotation($selector);
                $selector = implode(
                    ', ',
                    $this->selector->splitTopLevelSelectorList($selector),
                );
            }

            $scopeParentSelector = $scope->ruleExecutionState()->parentSelector();
            $isAtRootContext     = $scope->ruleExecutionState()->atRootContext() === true;

            if (
                $isAtRootContext
                && $scopeParentSelector !== null
                && str_contains($selector, '&')
                && ! str_contains($scopeParentSelector, '%')
            ) {
                $selector = $this->selector->resolveNestedSelector(
                    $selector,
                    $scopeParentSelector,
                );
            }

            $ruleCtx->parentSelector = $selector;
            $ruleCtx->selector       = $this->selector->normalizeSelectorList(
                $insideKeyframes ? $selector : $this->selector->applyExtendsToSelector(
                    $selector,
                ),
            );

            $trimmedSelector = trim($ruleCtx->selector);

            $ruleCtx->omitOwnRuleOutput = $this->selector->hasBogusTopLevelCombinatorSequence(
                $ruleCtx->selector,
            )
                || $this->selector->hasBogusSelectorPseudoCombinator($ruleCtx->selector)
                || str_ends_with($trimmedSelector, '>')
                || str_ends_with($trimmedSelector, '+')
                || str_ends_with($trimmedSelector, '~');

            if ($ruleCtx->omitOwnRuleOutput) {
                $this->diagnostics->warning(
                    implode(', ', [
                        "The selector \"$selector\" uses multiple consecutive combinators",
                        'which is deprecated and will be an error in a future release.',
                    ]),
                    $node->line,
                );
            }

            if ($this->selector->hasAdjacentCompoundSelectors($diagnosticSelector)) {
                $this->diagnostics->warning(
                    "The selector \"$diagnosticSelector\" uses adjacent compound selectors "
                    . '(e.g. "[attr]a"). This is not valid CSS and will be an error in a future release. '
                    . 'Add a combinator or whitespace between the compound selectors.',
                    $node->line,
                );
            }

            if ($ruleCtx->selector === '') {
                $outputState = $this->render->outputState();

                array_pop($outputState->deferral->atRootStack);
                array_pop($outputState->deferral->bubblingStack);

                return '';
            }
        }

        $scope->ruleExecutionState()->setParentSelector($ruleCtx->parentSelector);

        return null;
    }

    private function normalizeScientificNotation(string $selector): string
    {
        $length = strlen($selector);
        $result = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $selector[$i];

            if (($char === 'E' || $char === 'e') && $i > 0 && ctype_digit($selector[$i - 1])) {
                $j = $i + 1;

                if ($j < $length && ($selector[$j] === '+' || $selector[$j] === '-')) {
                    $j++;
                }

                if ($j < $length && ctype_digit($selector[$j])) {
                    $result .= 'e';

                    continue;
                }
            }

            $result .= $char;
        }

        return $result;
    }
}
