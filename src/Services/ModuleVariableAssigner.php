<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Utils\NameNormalizer;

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

        if (NameNormalizer::isPrivate($node->name)) {
            throw UndefinedSymbolException::variableInModule($node->module, $node->name);
        }

        $value = $this->evaluation->evaluate($node->value, $env);

        if ($moduleScope->findImportedVariableOrigin($node->name) !== null) {
            $moduleScope->setVariableLocal($node->name, $value, $node->default);

            return;
        }

        $origin = $moduleScope->findForwardedVariableOrigin($node->name);

        if ($origin !== null) {
            $originScope = $origin['scope'];
            $originName  = $origin['name'];

            while (true) {
                $originScope->setVariableLocal($originName, $value, $node->default);

                $forwarded = $originScope->findForwardedVariableOrigin($originName);

                if ($forwarded === null) {
                    break;
                }

                $originScope = $forwarded['scope'];
                $originName  = $forwarded['name'];
            }
        } else {
            $moduleScope->setVariableLocal($node->name, $value, $node->default);
        }
    }
}
