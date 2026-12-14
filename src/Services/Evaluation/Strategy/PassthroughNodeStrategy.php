<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;
use Override;

final readonly class PassthroughNodeStrategy implements EvaluationStrategyInterface
{
    public function __construct(private ValueFactory $values = new ValueFactory()) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof BooleanNode
            || $node instanceof ColorNode
            || $node instanceof NullNode
            || $node instanceof NumberNode;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        return $this->values->fromAst($node);
    }
}
