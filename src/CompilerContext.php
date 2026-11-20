<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Output\OutputOptimizer;
use Bugo\SCSS\Output\OutputRenderer;
use Bugo\SCSS\Runtime\CompilationSession;
use Bugo\SCSS\SourceMap\SourceMapGenerator;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\States\ExtendsState;
use Bugo\SCSS\States\ModuleState;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Values\ValueFactory;

final class CompilerContext
{
    public function __construct(
        public readonly FunctionRegistry $functionRegistry = new FunctionRegistry(),
        public readonly ValueFactory $valueFactory = new ValueFactory(),
        public readonly Serializer $colorSerializer = new Serializer(),
        public readonly SourceMapGenerator $sourceMapGenerator = new SourceMapGenerator(),
        public readonly OutputOptimizer $optimizer = new OutputOptimizer(),
        public readonly OutputRenderer $renderer = new OutputRenderer(),
        private CompilationSession $currentSession = new CompilationSession(),
    ) {
        $this->functionRegistry->bindModules($this->currentSession->builtinModuleBindings);
    }

    public function session(): CompilationSession
    {
        return $this->currentSession;
    }

    public function outputState(): OutputState
    {
        return $this->currentSession->outputState;
    }

    public function moduleState(): ModuleState
    {
        return $this->currentSession->moduleState;
    }

    public function callableDepth(): CallableDepth
    {
        return $this->currentSession->callableDepth;
    }

    public function extendsState(): ExtendsState
    {
        return $this->currentSession->outputState->extends;
    }

    public function sourceMapState(): SourceMapState
    {
        return $this->currentSession->sourceMapState;
    }

    public function currentSourceFile(): string
    {
        return $this->currentSession->currentSourceFile;
    }

    public function enterCompilation(string $sourceFile): CompilationSession
    {
        $previous = $this->currentSession;

        $this->currentSession = new CompilationSession(currentSourceFile: $sourceFile);

        $this->functionRegistry->bindModules($this->currentSession->builtinModuleBindings);

        return $previous;
    }

    public function leaveCompilation(CompilationSession $previous): void
    {
        $this->currentSession = $previous;

        $this->functionRegistry->bindModules($previous->builtinModuleBindings);
    }
}
