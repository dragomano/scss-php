<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Exceptions\ExtendOutsideStyleRuleException;
use Bugo\SCSS\Handlers\AtRuleNodeHandler;
use Bugo\SCSS\Handlers\BlockNodeHandler;
use Bugo\SCSS\Handlers\CommentNodeHandler;
use Bugo\SCSS\Handlers\DeclarationNodeHandler;
use Bugo\SCSS\Handlers\DefinitionNodeHandler;
use Bugo\SCSS\Handlers\DiagnosticNodeHandler;
use Bugo\SCSS\Handlers\FlowControlNodeHandler;
use Bugo\SCSS\Handlers\ModuleNodeHandler;
use Bugo\SCSS\Handlers\RootNodeHandler;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DebugNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ErrorNode;
use Bugo\SCSS\Nodes\ExtendNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\FunctionDeclarationNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MixinNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Nodes\WarnNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Runtime\TraversalContext;
use LogicException;

final readonly class CompilerVisitor
{
    public function __construct(
        private RootNodeHandler $root,
        private BlockNodeHandler $block,
        private DeclarationNodeHandler $declaration,
        private FlowControlNodeHandler $flow,
        private AtRuleNodeHandler $atRule,
        private ModuleNodeHandler $moduleLoad,
        private DiagnosticNodeHandler $diagnostic,
        private CommentNodeHandler $comment,
        private DefinitionNodeHandler $definition,
    ) {}

    public function compile(AstNode $node, TraversalContext $ctx): string
    {
        return match (true) {
            $node instanceof RootNode                 => $this->root->handle($node, $ctx),
            $node instanceof RuleNode                 => $this->block->handleRule($node, $ctx),
            $node instanceof DeclarationNode          => $this->declaration->handle(
                $node,
                $ctx,
            ),
            $node instanceof IfNode                   => $this->flow->handleIf($node, $ctx),
            $node instanceof ForNode                  => $this->flow->handleFor($node, $ctx),
            $node instanceof EachNode                 => $this->flow->handleEach($node, $ctx),
            $node instanceof WhileNode                => $this->flow->handleWhile($node, $ctx),
            $node instanceof IncludeNode              => $this->block->handleInclude(
                $node,
                $ctx,
            ),
            $node instanceof ContentNode              => $this->atRule->handleContent(
                $node,
                $ctx,
            ),
            $node instanceof DirectiveNode            => $this->atRule->handleDirective(
                $node,
                $ctx,
            ),
            $node instanceof SupportsNode             => $this->block->handleSupports(
                $node,
                $ctx,
            ),
            $node instanceof UseNode                  => $this->moduleLoad->handleUse(
                $node,
                $ctx,
            ),
            $node instanceof ImportNode               => $this->moduleLoad->handleImport(
                $node,
                $ctx,
            ),
            $node instanceof ForwardNode              => $this->moduleLoad->handleForward(
                $node,
                $ctx,
            ),
            $node instanceof AtRootNode               => $this->atRule->handleAtRoot(
                $node,
                $ctx,
            ),
            $node instanceof DebugNode                => $this->diagnostic->handleDebug(
                $node,
                $ctx,
            ),
            $node instanceof WarnNode                 => $this->diagnostic->handleWarn(
                $node,
                $ctx,
            ),
            $node instanceof ErrorNode                => $this->diagnostic->handleError(
                $node,
                $ctx,
            ),
            $node instanceof CommentNode              => $this->comment->handle($node, $ctx),
            $node instanceof VariableDeclarationNode  => $this->definition->handleVariableDeclaration(
                $node,
                $ctx,
            ),
            $node instanceof ModuleVarDeclarationNode => $this->definition->handleModuleVarDeclaration(
                $node,
                $ctx,
            ),
            $node instanceof MixinNode                => $this->definition->handleMixin(
                $node,
                $ctx,
            ),
            $node instanceof FunctionDeclarationNode  => $this->definition->handleFunction(
                $node,
                $ctx,
            ),
            $node instanceof ExtendNode               => $ctx->env->getCurrentScope()->ruleExecutionState()->parentSelector() === null
                ? throw new ExtendOutsideStyleRuleException()
                : '',
            default                                   => throw new LogicException(
                'Unsupported statement node: ' . $node::class,
            ),
        };
    }
}
