<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NamedColorCompressor;

use function is_numeric;
use function ltrim;
use function str_contains;
use function str_starts_with;

final readonly class NestedPropertyCompiler
{
    public function __construct(
        private Style $style,
        private Render $render,
        private Interpolation $interpolation,
        private NodeDispatcherInterface $dispatcher,
        private ModuleVariableAssignerInterface $moduleVariableAssigner,
        private NamedColorCompressor $colors,
        private AstValueEvaluatorInterface $valueEvaluator,
        private AstValueFormatterInterface $valueFormatter,
        private ExpressionParserInterface $parser,
    ) {}

    /**
     * @param array<int, AstNode> $children
     */
    public function compile(
        array $children,
        Environment $env,
        int $indent,
        string $baseProperty,
        ?string $baseValue = null,
    ): string {
        $outputState    = $this->render->outputState();
        $activeProperty = $outputState->nestedPropertyName;

        if ($activeProperty === null) {
            return $this->renderNestedPropertyBlock($children, $env, $indent, $baseProperty, $baseValue);
        }

        $outputState->nestedPropertyName = null;

        try {
            return $this->renderNestedPropertyBlock(
                $children,
                $env,
                $indent,
                $activeProperty . '-' . $baseProperty,
                $baseValue,
            );
        } finally {
            $outputState->nestedPropertyName = $activeProperty;
        }
    }

    /**
     * @param array<int, AstNode> $children
     */
    private function renderNestedPropertyBlock(
        array $children,
        Environment $env,
        int $indent,
        string $baseProperty,
        ?string $baseValue,
    ): string {
        $output           = '';
        $prefix           = $this->render->indentPrefix($indent);
        $hasOutput        = false;
        $lastRenderedLine = null;

        $s = $env->getCurrentScope();
        if ($s->ruleExecutionState()->parentSelector() === null) {
            $s->ruleExecutionState()->setParentSelector(new StringNode(''));
        }

        $s->ruleExecutionState()->setDeclarationGuard(true);

        if ($baseValue !== null) {
            $evaluatedBaseValue = $this->evaluateNestedPropertyBaseValue($baseValue, $env);

            $this->render->appendChunk($output, $prefix . $baseProperty . ': ' . $evaluatedBaseValue . ';');

            $hasOutput = true;
        }

        foreach ($children as $child) {
            if ($child instanceof VariableDeclarationNode) {
                $env->getCurrentScope()->setVariable(
                    $child->name,
                    $this->valueEvaluator->evaluate($child->value, $env),
                    $child->global,
                    $child->default,
                );

                continue;
            }

            if ($child instanceof ModuleVarDeclarationNode) {
                $this->moduleVariableAssigner->assign($child, $env);

                continue;
            }

            if ($child instanceof DeclarationNode) {
                $property       = $this->interpolation->interpolateText($child->property, $env);
                $fullProperty   = $baseProperty . '-' . $property;
                $evaluatedValue = $this->valueEvaluator->evaluate($child->value, $env);

                if ($evaluatedValue instanceof NullNode) {
                    continue;
                }

                if ($this->style === Style::COMPRESSED && ! str_starts_with($fullProperty, '--')) {
                    $evaluatedValue = $this->colors->compress($evaluatedValue);
                }

                $value     = $this->valueFormatter->format($evaluatedValue, $env);
                $value     = $this->interpolation->interpolateText($value, $env);
                $important = $child->important ? ' !important' : '';
                $line      = $prefix . $fullProperty . ': ' . $value . $important . ';';

                if ($hasOutput) {
                    $this->render->appendChunk($output, "\n");
                }

                $this->render->appendChunk($output, $line, $child);

                $hasOutput         = true;
                $lastRenderedLine = $child->line;

                continue;
            }

            if ($child instanceof ForNode) {
                $fromNode = $this->valueEvaluator->evaluate($child->from, $env);

                if (! $fromNode instanceof NumberNode) {
                    $formatted = $this->valueFormatter->format($fromNode, $env);

                    if (! is_numeric($formatted)) {
                        throw new InvalidLoopBoundaryException($formatted);
                    }

                    $fromNode = new NumberNode((float) $formatted);
                }

                $toNode = $this->valueEvaluator->evaluate($child->to, $env);

                if (! $toNode instanceof NumberNode) {
                    $formatted = $this->valueFormatter->format($toNode, $env);

                    if (! is_numeric($formatted)) {
                        throw new InvalidLoopBoundaryException($formatted);
                    }

                    $toNode = new NumberNode((float) $formatted);
                }

                $unit = $fromNode->unit;
                $from = (int) $fromNode->value;
                $to   = (int) $toNode->value;
                $step = $from <= $to ? 1 : -1;

                if (! $child->inclusive) {
                    $to -= $step;
                }

                $env->enterScope();

                try {
                    for ($i = $from; $step > 0 ? $i <= $to : $i >= $to; $i += $step) {
                        $env->getCurrentScope()->setVariable($child->variable, new NumberNode($i, $unit));

                        $chunk = $this->compile(
                            $child->body,
                            $env,
                            $indent,
                            $baseProperty,
                        );

                        if ($chunk !== '') {
                            if ($hasOutput) {
                                $this->render->appendChunk($output, "\n");
                            }

                            $this->render->appendChunk($output, $chunk, $child);

                            $hasOutput = true;
                        }
                    }
                } finally {
                    $env->exitScope();
                }

                continue;
            }

            if ($child instanceof RuleNode) {
                $childSelector  = $this->interpolation->interpolateText($child->selector, $env);
                $nestedProperty = NestedPropertyParser::parse($childSelector);

                if ($nestedProperty === null) {
                    continue;
                }

                $chunk = $this->compile(
                    $child->children,
                    $env,
                    $indent,
                    $baseProperty . '-' . $nestedProperty['property'],
                    $nestedProperty['value'],
                );
            } elseif ($child instanceof StatementNode) {
                $chunk = $this->compileNestedPropertyBlockChild($child, $env, $indent, $baseProperty);
            } else {
                continue;
            }

            if ($chunk === '') {
                continue;
            }

            if ($child instanceof CommentNode && $lastRenderedLine !== null && $child->line === $lastRenderedLine) {
                $this->render->appendChunk($output, ' ' . ltrim($chunk), $child);

                continue;
            }

            if ($hasOutput) {
                $this->render->appendChunk($output, "\n");
            }

            $this->render->appendChunk($output, $chunk, $child);

            $hasOutput = true;
        }

        return $output;
    }

    private function compileNestedPropertyBlockChild(
        StatementNode $child,
        Environment $env,
        int $indent,
        string $baseProperty,
    ): string {
        $outputState      = $this->render->outputState();
        $previousProperty = $outputState->nestedPropertyName;

        $outputState->nestedPropertyName = $baseProperty;

        try {
            return $this->render->trimAndAdjustState(
                $this->dispatcher->compileWithContext($child, new TraversalContext($env, $indent)),
            );
        } finally {
            $outputState->nestedPropertyName = $previousProperty;
        }
    }

    private function evaluateNestedPropertyBaseValue(string $value, Environment $env): string
    {
        try {
            $evaluated = $this->valueEvaluator->evaluate($this->parser->parseInlineExpression($value), $env);
        } catch (SassThrowable) {
            return $value;
        }

        if ($evaluated instanceof NullNode) {
            return '';
        }

        $formatted = $this->valueFormatter->format($evaluated, $env);

        if (str_contains($formatted, '#{')) {
            $formatted = $this->interpolation->interpolateText($formatted, $env);
        }

        return $formatted;
    }
}
