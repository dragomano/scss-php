<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers;

use Bugo\SCSS\Nodes\DebugNode;
use Bugo\SCSS\Nodes\ErrorNode;
use Bugo\SCSS\Nodes\WarnNode;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\DiagnosticDirectiveHandler;
use Bugo\SCSS\Services\DiagnosticType;

final readonly class DiagnosticNodeHandler
{
    public function __construct(private DiagnosticDirectiveHandler $directives) {}

    public function handleDebug(DebugNode $node, TraversalContext $ctx): string
    {
        $this->directives->handle(DiagnosticType::DEBUG, $node->message, $ctx->env, $node);

        return '';
    }

    public function handleWarn(WarnNode $node, TraversalContext $ctx): string
    {
        $this->directives->handle(DiagnosticType::WARNING, $node->message, $ctx->env, $node);

        return '';
    }

    public function handleError(ErrorNode $node, TraversalContext $ctx): never
    {
        $this->directives->handleError($node->message, $ctx->env, $node);
    }
}
