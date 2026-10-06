<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Utils\NameNormalizer;
use LogicException;

final readonly class VariableResolver
{
    public function resolve(string $name, Environment $env): AstNode
    {
        $currentScope = $env->getCurrentScope();

        if (NameHelper::hasNamespace($name)) {
            $parts = NameHelper::splitNamespacedName($name);

            $moduleName  = $parts['namespace'];
            $varName     = $parts['member'];
            $moduleScope = $currentScope->getModule($moduleName);

            if ($varName === '') {
                throw new LogicException('Qualified variable reference must include a member name.');
            }

            if (! $moduleScope) {
                throw ModuleResolutionException::notFound($moduleName);
            }

            if (NameNormalizer::isPrivate($varName)) {
                throw UndefinedSymbolException::variableInModule($moduleName, $varName);
            }

            $moduleValue = $moduleScope->getAstVariable($varName);

            if ($moduleValue === null) {
                throw UndefinedSymbolException::variableInModule($moduleName, $varName);
            }

            return $moduleValue;
        }

        $value = $currentScope->getAstVariable($name) ?? $env->findAstVariableInStackGlobals($name);

        if ($value === null) {
            throw UndefinedSymbolException::variable($name);
        }

        return $value;
    }
}
