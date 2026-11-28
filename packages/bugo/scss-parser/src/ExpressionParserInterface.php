<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Parser\ParseOptions;

interface ExpressionParserInterface
{
    public function parseInlineExpression(
        string $expr,
        ParseOptions $options = new ParseOptions(),
    ): AstNode;
}
