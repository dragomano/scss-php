<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers;

use Bugo\SCSS\Nodes\FunctionDeclarationNode;
use Bugo\SCSS\Nodes\MixinNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\ModuleVariableAssignerInterface;
use Bugo\SCSS\Services\VariableAssignment;
use Closure;

use function in_array;
use function str_replace;
use function strtolower;

final readonly class DefinitionNodeHandler
{
    private const array DEPRECATED_FUNCTION_NAMES = ['url', 'expression', 'element'];

    /** @param Closure(): string $importDirectory */
    public function __construct(
        private VariableAssignment $variables,
        private ModuleVariableAssignerInterface $moduleVariableAssigner,
        private DiagnosticService $diagnostics,
        private Closure $importDirectory,
    ) {}

    public function handleFunction(FunctionDeclarationNode $node, TraversalContext $ctx): string
    {
        if ($this->isDeprecatedName($node->name)) {
            $this->diagnostics->warning("Invalid function name: \"$node->name\"", $node->line);
        }

        $scope = $ctx->env->getCurrentScope();

        $scope->defineFunction(
            $node->name,
            $node->arguments,
            $node->body,
            false,
            null,
            $node->line,
            $scope->callableDirectory() ?? ($this->importDirectory)(),
        );

        return '';
    }

    public function handleMixin(MixinNode $node, TraversalContext $ctx): string
    {
        $scope = $ctx->env->getCurrentScope();

        $scope->defineMixin(
            $node->name,
            $node->arguments,
            $node->body,
            false,
            null,
            $node->line,
            $scope->callableDirectory() ?? ($this->importDirectory)(),
        );

        return '';
    }

    public function handleModuleVarDeclaration(
        ModuleVarDeclarationNode $node,
        TraversalContext $ctx,
    ): string {
        $this->moduleVariableAssigner->assign($node, $ctx->env);

        return '';
    }

    public function handleVariableDeclaration(
        VariableDeclarationNode $node,
        TraversalContext $ctx,
    ): string {
        $scope = $ctx->env->getCurrentScope();

        if (! $this->variables->assign(
            $node->name,
            $node->value,
            $node->global ? $scope->getGlobalScope() : $scope,
            $ctx->env,
            $node->default,
            $node->line,
        )) {
            return '';
        }

        $origin = $scope->findLegacyImportedVariableOrigin($node->name);

        $isForwardedOrigin = $origin !== null
            && $scope->findForwardedVariableOrigin($node->name) !== null;

        if (
            $origin !== null
            && (
                $this->isGlobalAssignment($node, $scope)
                || $isForwardedOrigin
            )
        ) {
            $value    = $scope->getVariable($node->name);
            $target   = $origin['scope']->findModuleVariableAssignmentTarget($origin['name']);
            $target ??= $origin;

            $target['scope']->setVariableLocal($target['name'], $value);
        }

        return '';
    }

    private function isGlobalAssignment(VariableDeclarationNode $node, Scope $scope): bool
    {
        if ($node->global) {
            return true;
        }

        $global = $scope->getGlobalScope();

        if ($scope === $global) {
            return true;
        }

        return $scope->isFlowControlScope() && $scope->getParent() === $global;
    }

    private function isDeprecatedName(string $name): bool
    {
        return in_array(
            strtolower(str_replace('_', '-', $name)),
            self::DEPRECATED_FUNCTION_NAMES,
            true,
        );
    }
}
