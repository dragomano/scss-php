<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;

use function in_array;
use function str_starts_with;
use function strtolower;
use function trim;

final readonly class PlainCssRenderer
{
    public function __construct(
        private NodeDispatcherInterface $dispatcher,
        private Render $render,
        private Text $text,
        private Selector $selector,
    ) {}

    public function render(RootNode $root, Environment $env): string
    {
        $previous = $env->plainCss;

        $env->plainCss = true;

        try {
            return $this->renderChildren($root->children, $env, 0, true);
        } finally {
            $env->plainCss = $previous;
        }
    }

    private function renderChild(
        AstNode $child,
        Environment $env,
        int $indent,
        bool $isTopLevel = false,
    ): string {
        if ($child instanceof RuleNode) {
            return $this->renderCssRule($child, $env, $indent, $isTopLevel);
        }

        if ($child instanceof SupportsNode) {
            return $this->renderCssDirective($child, $env, $indent);
        }

        if ($child instanceof DirectiveNode) {
            if ($child->hasBlock) {
                return $this->renderCssDirective($child, $env, $indent);
            }

            if (strtolower($child->name) === 'import') {
                $output = '';

                $text = $this->render->indentPrefix($indent)
                    . '@import'
                    . ($child->prelude === '' ? '' : ' ' . $child->prelude)
                    . ';';

                $this->render->appendChunk($output, $text, $child);

                return $output;
            }
        }

        if ($child instanceof ImportNode) {
            $prefix = $this->render->indentPrefix($indent);
            $out    = '';

            foreach ($child->imports as $import) {
                $this->render->appendChunk($out, ($out === '' ? '' : "\n")
                    . $prefix
                    . '@import '
                    . $import
                    . ';');
            }

            return $out;
        }

        if (! $child instanceof StatementNode) {
            return '';
        }

        $compiled = $this->dispatcher->compileWithContext(
            $child,
            new TraversalContext(
                $env,
                $indent,
                true,
            ),
        );

        if (! $child instanceof DeclarationNode) {
            return $compiled;
        }

        $out = '';

        $this->render->appendChunk($out, $compiled, $child);

        return $out;
    }

    /**
     * @param array<AstNode> $children
     */
    private function renderChildren(
        array $children,
        Environment $env,
        int $indent,
        bool $isTopLevel = false,
    ): string {
        $out = '';

        foreach ($children as $child) {
            $compiled = $this->render->captureOutput(fn(): string => $this->renderChild(
                $child,
                $env,
                $indent,
                $isTopLevel,
            ));

            if ($compiled->content() === '') {
                continue;
            }

            if ($out !== '') {
                $this->render->appendChunk($out, "\n");
            }

            $this->render->appendOutputChunk($out, $compiled);
        }

        return $out;
    }

    private function renderCssRule(
        RuleNode $node,
        Environment $env,
        int $indent,
        bool $isTopLevel,
    ): string {
        $isCssFunctionBody = str_starts_with(strtolower(trim($node->selector)), '@function --');

        $scope   = $env->getCurrentScope();
        $restore = $scope->isInsideCssFunctionBody();

        if ($isCssFunctionBody) {
            $scope->setInsideCssFunctionBody(true);
        }

        try {
            return $this->renderCssRuleBody($node, $env, $indent, $isTopLevel);
        } finally {
            $scope->setInsideCssFunctionBody($restore);
        }
    }

    private function renderCssRuleBody(
        RuleNode $node,
        Environment $env,
        int $indent,
        bool $isTopLevel,
    ): string {
        $prefix   = $this->render->indentPrefix($indent);
        $selector = $this->selector->applyExtendsToSelector($node->selector);
        $bubbling = [];
        $regular  = [];

        foreach ($node->children as $child) {
            $bubblingAtRule = $isTopLevel ? $this->isBubblingAtRule($child) : null;

            if ($bubblingAtRule !== null) {
                $bubbling[] = $bubblingAtRule;
            } else {
                $regular[] = $child;
            }
        }

        $out     = '';
        $content = $this->captureChildren($regular, $env, $indent + 1);

        if ($content->content() !== '') {
            $this->render->appendChunk($out, $prefix . $selector . " {\n", $node);
            $this->render->appendOutputChunk($out, $content);
            $this->render->appendChunk($out, "\n" . $prefix . '}');
        }

        foreach ($bubbling as $atRule) {
            if ($out !== '') {
                $this->render->appendChunk($out, "\n");
            }

            $innerPrefix = $this->render->indentPrefix($indent + 1);

            $this->render->appendChunk(
                $out,
                $prefix . $this->atRuleHeader($atRule) . " {\n",
                $atRule,
            );

            $this->render->appendChunk($out, $innerPrefix . $selector . " {\n", $node);

            $out .= $this->renderChildren($atRule->body, $env, $indent + 2);

            $this->render->appendChunk($out, "\n" . $innerPrefix . "}\n" . $prefix . '}');
        }

        return $out;
    }

    private function renderCssDirective(
        SupportsNode|DirectiveNode $node,
        Environment $env,
        int $indent,
    ): string {
        $header  = $this->render->indentPrefix($indent) . $this->atRuleHeader($node);
        $content = $this->captureChildren($node->body, $env, $indent + 1);
        $out     = '';

        if ($content->content() === '') {
            $this->render->appendChunk($out, $header . ' {}', $node);

            return $out;
        }

        $this->render->appendChunk($out, $header . " {\n", $node);
        $this->render->appendOutputChunk($out, $content);
        $this->render->appendChunk($out, "\n" . $this->render->indentPrefix($indent) . '}');

        return $out;
    }

    /** @param array<AstNode> $children */
    private function captureChildren(
        array $children,
        Environment $env,
        int $indent,
    ): OutputChunk {
        return $this->render->captureOutput(fn(): string => $this->renderChildren(
            $children,
            $env,
            $indent,
        ));
    }

    private function isBubblingAtRule(AstNode $node): SupportsNode|DirectiveNode|null
    {
        if ($node instanceof SupportsNode) {
            return $node;
        }

        if (! $node instanceof DirectiveNode || ! $node->hasBlock) {
            return null;
        }

        if (in_array(
            strtolower($node->name),
            [
                'keyframes',
                'font-face',
                'layer',
                'charset',
            ],
            true,
        )) {
            return null;
        }

        return $node;
    }

    private function atRuleHeader(SupportsNode|DirectiveNode $node): string
    {
        if ($node instanceof SupportsNode) {
            return '@supports ' . $node->condition;
        }

        $prelude = $node->prelude;

        if ($prelude !== '' && strtolower($node->name) === 'media') {
            $prelude = $this->text->normalizePlainCssMediaQueryPrelude($prelude);
        }

        return '@' . $node->name . ($prelude === '' ? '' : ' ' . $prelude);
    }
}
