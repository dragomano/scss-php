<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashList;

final readonly class DiagnosticMessageEvaluator
{
    public function __construct(
        private ValueEvaluatorInterface $evaluation,
        private ArithmeticListEvaluatorInterface $arithmeticLists,
        private NamedColorCompressor $colors,
    ) {}

    public function evaluate(
        AstNode $node,
        Environment $env,
        bool $compressColors = false,
    ): SassValue {
        if ($node instanceof ListNode && SlashList::containsToken($node, true)) {
            $evaluated = $this->evaluation->evaluate(
                $node,
                $env,
                EvaluationOptions::default()->withSkipSlashArithmetic(),
            );
        } else {
            $evaluated = $this->evaluation->evaluate(
                $node,
                $env,
                EvaluationOptions::default(),
            );

            if ($evaluated instanceof SassList) {
                $evaluated = $this->arithmeticLists->evaluate(
                    $evaluated,
                    false,
                    $env,
                ) ?? $evaluated;
            }
        }

        return $compressColors ? $this->colors->compress($evaluated) : $evaluated;
    }
}
