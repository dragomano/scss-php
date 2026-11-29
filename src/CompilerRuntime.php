<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\ExtendsGraphResolver;
use Bugo\SCSS\Services\ExtendsResolver;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\PlainCssRenderer;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\Text;

final readonly class CompilerRuntime
{
    public function __construct(
        private CompilerFrontend $frontend,
        private NodeDispatcherInterface $dispatcher,
        private Module $module,
        private AstValueEvaluatorInterface&ValueEvaluatorInterface $evaluation,
        private Condition $condition,
        private ExtendsResolver $extends,
        private ExtendsGraphResolver $extendsGraph,
        private Selector $selector,
        private Text $text,
        private Render $render,
        private PlainCssRenderer $plainCssRenderer,
        private DiagnosticService $diagnostics,
        private DeferredChunkManager $deferredChunks,
    ) {}

    public function frontend(): CompilerFrontend
    {
        return $this->frontend;
    }

    public function dispatcher(): NodeDispatcherInterface
    {
        return $this->dispatcher;
    }

    public function module(): Module
    {
        return $this->module;
    }

    public function evaluation(): AstValueEvaluatorInterface&ValueEvaluatorInterface
    {
        return $this->evaluation;
    }

    public function condition(): Condition
    {
        return $this->condition;
    }

    public function extends(): ExtendsResolver
    {
        return $this->extends;
    }

    public function extendsGraph(): ExtendsGraphResolver
    {
        return $this->extendsGraph;
    }

    public function selector(): Selector
    {
        return $this->selector;
    }

    public function text(): Text
    {
        return $this->text;
    }

    public function render(): Render
    {
        return $this->render;
    }

    public function plainCssRenderer(): PlainCssRenderer
    {
        return $this->plainCssRenderer;
    }

    public function diagnostics(): DiagnosticService
    {
        return $this->diagnostics;
    }

    public function deferredChunks(): DeferredChunkManager
    {
        return $this->deferredChunks;
    }
}
