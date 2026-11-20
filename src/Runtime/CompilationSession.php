<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\States\ModuleState;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\States\SourceMapState;

final readonly class CompilationSession
{
    public function __construct(
        public ModuleState $moduleState = new ModuleState(),
        public OutputState $outputState = new OutputState(),
        public ConditionCacheState $conditionCacheState = new ConditionCacheState(),
        public SourceMapState $sourceMapState = new SourceMapState(),
        public BuiltinModuleBindings $builtinModuleBindings = new BuiltinModuleBindings(),
        public string $currentSourceFile = 'input.scss',
        public CallableDepth $callableDepth = new CallableDepth(),
        public ArgumentListKeywordAccess $keywordAccess = new ArgumentListKeywordAccess(),
    ) {}
}
