<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;

final readonly class PassthroughNodeStrategy implements EvaluationStrategyInterface
{
    public function supports(AstNode $node): bool
    {
        return $node instanceof BooleanNode
            || $node instanceof ColorNode
            || $node instanceof FunctionReference
            || $node instanceof MixinReference
            || $node instanceof ModuleReference
            || $node instanceof NullNode
            || $node instanceof NumberNode;
    }

    public function evaluate(AstNode $node, Environment $env, EvaluationOptions $options): AstNode
    {
        return $node;
    }
}
