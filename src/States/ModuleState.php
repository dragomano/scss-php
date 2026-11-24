<?php

declare(strict_types=1);

namespace Bugo\SCSS\States;

use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Runtime\ConfigurationIdentity;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\SassValue;

final class ModuleState
{
    /** @var list<array{target: Scope, exports: Scope|null}> */
    public array $inlineForwardContexts = [];

    /** @var array<string, LoadedModule> */
    private array $loadedModules = [];

    /** @var array<string, LoadedModule> */
    private array $modulesById = [];

    /** @var array<string, LoadedModule> */
    public array $importedModules = [];

    /** @var array<string, array{id?: string, scope: Scope, css: OutputChunk}> */
    public array $forwardedModules = [];

    /** @var array<string, bool> */
    public array $emittedForwardCss = [];

    /** @var array<string, bool> */
    public array $emittedUseCss = [];

    /** @var array<string, bool> */
    public array $emittedModuleCss = [];

    /** @var array<string, LoadedModule> */
    public array $anonymousUseModules = [];

    public int $importEvaluationDepth = 0;

    public bool $hasUseDirective = false;

    /** @var array<string, bool> */
    public array $loadingFiles = [];

    /** @var array<string, LoadedFile> */
    public array $prefetchedFiles = [];

    /** @var array<string, RootNode> */
    public array $prefetchedAsts = [];

    public string $currentModuleId = '';

    public ?string $importDirectory = null;

    public string $currentImportRoot = '';

    /** @var array<string, array<string, OutputChunk>> */
    public array $branchModuleCss = [];

    /** @var array<string, array<string, bool>> */
    public array $branchCompileFiles = [];

    /** @var array<string, array<string, bool>> */
    public array $branchEmittedCss = [];

    /**
     * Emitted-CSS snapshot taken when the current @import evaluation started.
     *
     * @var array{forward: array<string, bool>, use: array<string, bool>, module: array<string, bool>}|null
     */
    public ?array $importEmittedSnapshot = null;

    public int $branchSessionDepth = 0;

    private ?ConfigurationIdentity $configurationIdentity = null;

    /** @param array<string, SassValue> $configuration */
    public function forwardCacheKey(string $path, array $configuration): string
    {
        if ($configuration === []) {
            return $path;
        }

        $this->configurationIdentity ??= new ConfigurationIdentity();

        return $path . "\0" . $this->configurationIdentity->key($configuration);
    }

    public function registerModule(
        string $namespace,
        string $id,
        Scope $scope,
        OutputChunk $css,
    ): void {
        $this->addByNamespace($namespace, new LoadedModule($id, $scope, $css));
    }

    public function getByNamespace(string $namespace): ?LoadedModule
    {
        return $this->loadedModules[$namespace] ?? null;
    }

    public function getById(string $id): ?LoadedModule
    {
        return $this->modulesById[$id] ?? null;
    }

    public function findByScope(Scope $scope): ?LoadedModule
    {
        foreach ($this->modulesById as $module) {
            if ($module->scope === $scope) {
                return $module;
            }
        }

        return null;
    }

    public function hasNamespace(string $namespace): bool
    {
        return isset($this->loadedModules[$namespace]);
    }

    public function addByNamespace(string $namespace, LoadedModule $module): void
    {
        $this->loadedModules[$namespace] = $module;
        $this->addById($module);
    }

    public function addById(LoadedModule $module): void
    {
        $this->modulesById[$module->id] = $module;
    }

    public function prefetchModule(
        string $parentId,
        string $url,
        string $path,
        string $content,
        RootNode $ast,
    ): void {
        $this->prefetchedFiles[$parentId . "\0" . $url] = new LoadedFile($path, $content);

        $this->prefetchedAsts[$path] = $ast;
    }

    public function prefetchedFile(string $url): ?LoadedFile
    {
        return $this->prefetchedFiles[$this->currentModuleId . "\0" . $url] ?? null;
    }

    public function prefetchedAst(string $path): ?RootNode
    {
        return $this->prefetchedAsts[$path] ?? null;
    }

    /**
     * @return array{forward: array<string, bool>, use: array<string, bool>, module: array<string, bool>}
     */
    public function takeEmittedCssState(): array
    {
        $snapshot = [
            'forward' => $this->emittedForwardCss,
            'use'     => $this->emittedUseCss,
            'module'  => $this->emittedModuleCss,
        ];

        $this->emittedForwardCss = [];
        $this->emittedUseCss     = [];
        $this->emittedModuleCss  = [];

        return $snapshot;
    }

    /**
     * @param array{forward: array<string, bool>, use: array<string, bool>, module: array<string, bool>} $snapshot
     */
    public function restoreEmittedCssState(array $snapshot): void
    {
        $this->emittedForwardCss = $snapshot['forward'];
        $this->emittedUseCss     = $snapshot['use'];
        $this->emittedModuleCss  = $snapshot['module'];
    }
}
