<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;

use function ltrim;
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
        private CompilerFrontend $parser,
        private bool $compressNamedColors = true,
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
        ?RuleNode $origin = null,
    ): string {
        $outputState    = $this->render->outputState();
        $activeProperty = $outputState->nestedPropertyName;

        if ($activeProperty === null) {
            return $this->renderNestedPropertyBlock(
                $children,
                $env,
                $indent,
                $baseProperty,
                $baseValue,
                $origin,
            );
        }

        $outputState->nestedPropertyName = null;

        try {
            return $this->renderNestedPropertyBlock(
                $children,
                $env,
                $indent,
                $activeProperty . '-' . $baseProperty,
                $baseValue,
                $origin,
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
        ?RuleNode $origin,
    ): string {
        $output           = '';
        $prefix           = $this->render->indentPrefix($indent);
        $hasOutput        = false;
        $lastRenderedLine = null;

        $s = $env->getCurrentScope();
        if ($s->ruleExecutionState()->parentSelector() === null) {
            $s->ruleExecutionState()->setParentSelector('');
        }

        $s->ruleExecutionState()->setDeclarationGuard(true);

        if ($baseValue !== null) {
            $evaluatedBaseValue = $this->evaluateNestedPropertyBaseValue(
                $baseValue,
                $env,
                $origin,
            );

            $this->render->appendChunk(
                $output,
                $prefix . $baseProperty . ': ' . $evaluatedBaseValue . ';',
                $origin,
            );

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
                $property       = $this->interpolation->interpolateText(
                    $child->property,
                    $env,
                    $child,
                );
                $fullProperty   = $baseProperty . '-' . $property;
                $evaluatedValue = $this->valueEvaluator->evaluate($child->value, $env);

                if ($evaluatedValue instanceof SassNull) {
                    continue;
                }

                if (
                    $this->compressNamedColors
                    && $this->style === Style::COMPRESSED
                    && ! str_starts_with($fullProperty, '--')
                ) {
                    $evaluatedValue = $this->colors->compress($evaluatedValue);
                }

                $value     = $this->render->formatValue($evaluatedValue);
                $important = $child->important ? ' !important' : '';
                $line      = $prefix . $fullProperty . ': ' . $value . $important . ';';

                if ($hasOutput) {
                    $this->render->appendChunk($output, "\n");
                }

                $this->render->appendChunk($output, $line, $child);

                $hasOutput        = true;
                $lastRenderedLine = $child->layoutLine();

                continue;
            }

            if ($child instanceof ForNode) {
                $format = $this->render->formatLoopBoundary(...);

                $fromValue = LoopBoundary::requireNumber(
                    $this->valueEvaluator->evaluate($child->from, $env),
                    $format,
                );

                $toValue = LoopBoundary::requireNumber(
                    $this->valueEvaluator->evaluate($child->to, $env),
                    $format,
                );

                $unit = $fromValue->unit;
                $from = (int) $fromValue->value;
                $to   = (int) $toValue->value;
                $step = $from <= $to ? 1 : -1;

                if (! $child->inclusive) {
                    $to -= $step;
                }

                $env->enterScope();

                try {
                    for ($i = $from; $step > 0 ? $i <= $to : $i >= $to; $i += $step) {
                        $env->getCurrentScope()->setVariable(
                            $child->variable,
                            new SassNumber($i, $unit),
                        );

                        $saved = $this->render->collectSourceMappings()
                            ? $this->render->savePosition()
                            : null;

                        $mappedChunk = null;

                        try {
                            $chunk = $this->compile($child->body, $env, $indent, $baseProperty);

                            if ($saved !== null) {
                                $mappedChunk = $this->render->createDeferredChunk(
                                    $chunk,
                                    $saved,
                                );
                            }
                        } finally {
                            if ($saved !== null) {
                                $this->render->restorePosition($saved);
                            }
                        }

                        if ($chunk !== '') {
                            if ($hasOutput) {
                                $this->render->appendChunk($output, "\n");
                            }

                            if ($mappedChunk !== null) {
                                $this->render->appendDeferredChunk($output, $mappedChunk);
                            } else {
                                $this->render->appendChunk($output, $chunk, $child);
                            }

                            $hasOutput = true;
                        }
                    }
                } finally {
                    $env->exitScope();
                }

                continue;
            }

            if (! $child instanceof StatementNode) {
                continue;
            }

            $saved = $this->render->collectSourceMappings()
                ? $this->render->savePosition()
                : null;

            $mappedChunk = null;

            try {
                if ($child instanceof RuleNode) {
                    $childSelector  = $this->interpolation->interpolateText(
                        $child->selector,
                        $env,
                        $child,
                    );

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
                        $child,
                    );
                } else {
                    $chunk = $this->compileNestedPropertyBlockChild(
                        $child,
                        $env,
                        $indent,
                        $baseProperty,
                    );
                }

                if ($saved !== null) {
                    $mappedChunk = $this->render->createDeferredChunk($chunk, $saved);
                }
            } finally {
                if ($saved !== null) {
                    $this->render->restorePosition($saved);
                }
            }

            if ($chunk === '') {
                continue;
            }

            if (
                $child instanceof CommentNode
                && $lastRenderedLine !== null
                && $child->layoutLine() === $lastRenderedLine
            ) {
                $this->render->appendChunk(
                    $output,
                    ' ' . ltrim($chunk),
                    $child,
                );

                continue;
            }

            if ($hasOutput) {
                $this->render->appendChunk($output, "\n");
            }

            if ($mappedChunk !== null) {
                $this->render->appendDeferredChunk($output, $mappedChunk);
            } else {
                $this->render->appendChunk($output, $chunk, $child);
            }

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
            return $this->render->trimAndAdjustState($this->dispatcher->compileWithContext(
                $child,
                new TraversalContext($env, $indent),
            ), );
        } finally {
            $outputState->nestedPropertyName = $previousProperty;
        }
    }

    private function evaluateNestedPropertyBaseValue(
        string $value,
        Environment $env,
        ?RuleNode $origin,
    ): string {
        try {
            $evaluated = $this->valueEvaluator->evaluate(
                $this->parser->parseIn($value, $this->parser->sourceFor($origin, $value)),
                $env,
            );
        } catch (SassThrowable) {
            return $value;
        }

        if ($evaluated instanceof SassNull) {
            return '';
        }

        return $this->render->formatValue($evaluated);
    }
}
