<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\RawVariableBinding;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Values\SassValue;
use Closure;
use LogicException;

final readonly class VariableResolver
{
    /**
     * @param ValueEvaluatorInterface $evaluation
     * @param bool $useLexicalScope
     * @param (Closure(): SourceMapState)|null $sourceMaps
     */
    public function __construct(
        private ValueEvaluatorInterface $evaluation,
        private bool $useLexicalScope = false,
        private ?Closure $sourceMaps = null,
    ) {}

    public function resolve(
        string $name,
        Environment $env,
        ?EvaluationOptions $options = null,
    ): SassValue {
        $entry = $this->findBinding($name, $env);

        return $entry instanceof RawVariableBinding
            ? $this->evaluation->evaluate(
                $entry->expression,
                $env,
                $options ?? EvaluationOptions::default(),
            )
            : $entry->value;
    }

    public function sourcePosition(string $name, Environment $env): ?SourceMapOrigin
    {
        $entry = $this->findBinding($name, $env);

        return $entry instanceof VariableEntry ? $entry->valuePosition : null;
    }

    public function expressionPosition(AstNode $expression, Environment $env): ?SourceMapOrigin
    {
        if ($expression instanceof VariableReferenceNode) {
            return $this->sourcePosition($expression->name, $env);
        }

        if (
            ($expression instanceof StringNode
                || $expression instanceof ColorNode)
            && $expression->line > 0
        ) {
            return new SourceMapOrigin(
                $expression->sourcePosition(),
                $this->sourceMaps === null ? 0 : ($this->sourceMaps)()->sourceIndex(
                    $expression,
                ),
            );
        }

        return null;
    }

    private function findBinding(
        string $name,
        Environment $env,
    ): VariableEntry|RawVariableBinding {
        if (NameHelper::hasNamespace($name)) {
            $parts       = NameHelper::splitNamespacedName($name);
            $moduleName  = $parts['namespace'];
            $varName     = $parts['member'];
            $moduleScope = $env->getCurrentScope()->getModule($moduleName);

            if ($varName === '') {
                throw new LogicException(
                    'Qualified variable reference must include a member name.',
                );
            }

            if (! $moduleScope) {
                throw ModuleResolutionException::notFound($moduleName);
            }

            $entry = $moduleScope->findModuleVariableEntry($varName);

            if ($entry === null) {
                throw UndefinedSymbolException::variableInModule($moduleName, $varName);
            }

            return $entry;
        }

        $entry = $this->useLexicalScope
            ? $env->getCurrentScope()->findVariableBinding($name)
            : $env->findVariableBinding($name);

        if ($entry === null) {
            throw UndefinedSymbolException::variable($name);
        }

        return $entry;
    }
}
