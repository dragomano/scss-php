<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Environment;

final readonly class VariableDeclarationApplier implements VariableDeclarationApplierInterface
{
    public function __construct(
        private ModuleVariableAssignerInterface $moduleVariableAssigner,
        private VariableAssignment $variables,
    ) {}

    public function apply(AstNode $node, Environment $env): bool
    {
        if ($node instanceof VariableDeclarationNode) {
            $currentScope = $env->getCurrentScope();
            $targetName   = $node->name;

            if ($node->global) {
                $targetScope = $currentScope->moduleGlobalTarget();

                if ($targetScope === null || ! $targetScope->hasVariableSlot($node->name)) {
                    $origin = $currentScope->findLegacyImportedVariableOrigin($node->name);

                    if ($origin !== null) {
                        $target = $origin['scope']->findModuleVariableAssignmentTarget(
                            $origin['name'],
                        );
                        $origin = $target ?? $origin;
                    }

                    $targetScope = $origin['scope'] ?? $currentScope->getGlobalScope();
                    $targetName  = $origin['name'] ?? $node->name;
                }
            } else {
                $targetScope = $currentScope;
            }

            $this->variables->assign(
                $targetName,
                $node->value,
                $targetScope,
                $env,
                $node->default,
                $node->line,
            );

            return true;
        }

        if ($node instanceof ModuleVarDeclarationNode) {
            $this->moduleVariableAssigner->assign($node, $env);

            return true;
        }

        return false;
    }
}
