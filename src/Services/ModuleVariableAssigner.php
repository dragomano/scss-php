<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Runtime\Environment;

final readonly class ModuleVariableAssigner implements ModuleVariableAssignerInterface
{
    public function __construct(
        private FunctionRegistry $registry,
        private AstValueEvaluatorInterface $evaluation,
    ) {}

    public function assign(ModuleVarDeclarationNode $node, Environment $env): void
    {
        if ($this->registry->isBuiltinAlias($node->module)) {
            throw new CannotModifyBuiltInVariableException();
        }

        $moduleScope = $env->getCurrentScope()->getModule($node->module);

        if (! $moduleScope) {
            throw ModuleResolutionException::notFound($node->module);
        }

        $entry = $moduleScope->findModuleVariableEntry($node->name);

        if ($entry === null) {
            throw UndefinedSymbolException::variableInModule($node->module, $node->name);
        }

        $origin    = $moduleScope->findModuleVariableAssignmentTarget($node->name);
        $target    = $origin['scope'] ?? $moduleScope;
        $isBuiltin = $target->isBuiltinModuleScope();

        if ($isBuiltin && $node->default && ! $entry->isNull()) {
            return;
        }

        $value = $this->evaluation->evaluate($node->value, $env);

        if ($isBuiltin) {
            throw new CannotModifyBuiltInVariableException();
        }

        $target->setVariableLocal(
            $origin['name'] ?? $node->name,
            $value,
            $node->default,
        );
    }
}
