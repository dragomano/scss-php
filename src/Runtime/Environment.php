<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use function array_pop;
use function count;

final class Environment
{
    public bool $plainCss = false;

    /** @var array<int, Scope> */
    private array $scopeStack = [];

    private readonly Scope $evaluationRoot;

    public function __construct(
        private Scope $currentScope = new Scope(),
        public readonly ArgumentListKeywordAccess $keywordAccess = new ArgumentListKeywordAccess(),
    ) {
        $this->evaluationRoot = $currentScope->getGlobalScope();
    }

    public function enterScope(?Scope $parent = null, ?string $callableDirectory = null): void
    {
        $this->scopeStack[] = $this->currentScope;
        $this->currentScope = new Scope(
            $parent ?? $this->currentScope,
            callableDirectory: $callableDirectory,
        );
    }

    public function exitScope(): void
    {
        if ($this->scopeStack !== []) {
            $poppedScope = array_pop($this->scopeStack);

            $this->currentScope = $poppedScope;

            return;
        }

        if ($this->currentScope->getParent() !== null) {
            $this->currentScope = $this->currentScope->getParent();
        }
    }

    public function getCurrentScope(): Scope
    {
        return $this->currentScope;
    }

    public function getGlobalScope(): Scope
    {
        return $this->currentScope->getGlobalScope();
    }

    public function getGlobalVariableScope(string $name): Scope
    {
        return $this->currentScope->legacyGlobalScope($name, $this->evaluationRoot)
            ?? $this->getGlobalScope();
    }

    public function findVariableBinding(
        string $name,
        bool $lexicalOnly = false,
    ): VariableEntry|RawVariableBinding|null {
        $entry = $this->currentScope->findVariableBinding($name, $this->evaluationRoot);

        if ($entry !== null || $lexicalOnly) {
            return $entry;
        }

        for ($i = count($this->scopeStack) - 1; $i >= 0; $i--) {
            $entry = $this->scopeStack[$i]->getGlobalScope()->findVariableBinding($name);

            if ($entry !== null) {
                return $entry;
            }
        }

        return null;
    }
}
