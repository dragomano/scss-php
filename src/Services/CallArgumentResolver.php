<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;

use function array_merge;

final readonly class CallArgumentResolver
{
    public function __construct(
        private AstValueEvaluatorInterface $valueEvaluator,
        private SlashDivisionEvaluator $spreadValues,
        private ?AstValueEvaluatorInterface $skipConcatenationEvaluator = null,
    ) {}

    /**
     * @param array<int, AstNode> $arguments
     */
    public function resolveCallArguments(
        array $arguments,
        Environment $env,
        bool $skipConcatenation = false,
        bool $explicitKeywordsWin = false,
    ): ResolvedCallArguments {
        $evaluator = $skipConcatenation && $this->skipConcatenationEvaluator !== null
            ? $this->skipConcatenationEvaluator
            : $this->valueEvaluator;

        $positional  = [];
        $spread      = [];
        $named       = [];
        $spreadNamed = [];
        $separator   = 'comma';
        $spreadCount = 0;

        foreach ($arguments as $argument) {
            if ($argument instanceof SpreadArgumentNode) {
                $value    = $evaluator->evaluate($argument->value, $env);
                $expanded = ResolvedCallArguments::fromSpreadValue($value);

                $env->keywordAccess->markForwarded($value);

                $spreadCount++;

                if ($spreadCount === 1) {
                    $separator = $expanded->separator;
                }

                foreach ($expanded->positional as $value) {
                    $spread[] = $this->spreadValues->applySlashArithmetic($value);
                }

                foreach ($expanded->named as $name => $value) {
                    $value = $this->spreadValues->applySlashArithmetic($value);
                    if ($explicitKeywordsWin) {
                        $spreadNamed[$name] = $value;
                    } else {
                        $named[$name] = $value;
                    }
                }

                continue;
            }

            if ($argument instanceof NamedArgumentNode) {
                $named[$argument->name] = $evaluator->evaluate($argument->value, $env);

                continue;
            }

            $positional[] = $evaluator->evaluate($argument, $env);
        }

        return new ResolvedCallArguments(
            array_merge($positional, $spread),
            $named + $spreadNamed,
            $spreadCount === 1 ? $separator : 'comma',
        );
    }
}
