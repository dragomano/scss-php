<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Scope;

final class GlobalVariableSlotInitializer
{
    /**
     * @param array<int, AstNode> $statements
     */
    public static function initialize(array $statements, Scope $scope): void
    {
        foreach ($statements as $statement) {
            if ($statement instanceof VariableDeclarationNode) {
                if ($statement->global && ! $scope->hasVariable($statement->name)) {
                    $scope->setVariable($statement->name, new NullNode());
                }

                continue;
            }

            if ($statement instanceof StatementNode) {
                self::initialize($statement->getChildren(), $scope);
            }

            if ($statement instanceof IfNode) {
                foreach ($statement->elseIfBranches as $branch) {
                    self::initialize($branch->body, $scope);
                }
            }
        }
    }
}
