<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Runtime\CompilationSession;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\States\ExtendsState;
use Closure;
use Throwable;

use function array_diff;
use function array_diff_key;
use function array_keys;
use function array_push;
use function array_reverse;
use function array_shift;
use function array_values;
use function count;
use function dirname;
use function str_contains;
use function str_starts_with;

/**
 * @phpstan-import-type BoxMeta from ExtendsResolver
 * @phpstan-import-type ExtensionStore from ExtendsResolver
 * @phpstan-type ModuleGraph array{
 *     post: list<string>,
 *     seen: array<string, true>,
 *     upstream: array<string, array<string, true>>,
 *     importEdges: array<string, array<string, true>>,
 *     importTargets: array<string, array<string, string>>,
 *     loadCssRoots: array<string, true>,
 *     asts: array<string, RootNode>,
 *     stores: array<string, ExtensionStore>,
 *     metas: array<string, BoxMeta>,
 *     contexts: array<string, array<string, array<string, true>>>,
 *     breaks: array<string, array<string, bool>>,
 *     hasExtend: bool
 * }
 * @phpstan-type CollectionSnapshot array{
 *     events: array<int, array{
 *         type: 'rule',
 *         boxId: int,
 *         rawParts: array<int, string>,
 *         resolvedParts: array<int, string>,
 *         lineBreaks: array<string, bool>,
 *         context: string
 *     }|array{
 *         type: 'extend',
 *         boxId: int,
 *         target: string,
 *         context: string,
 *         optional: bool,
 *         priority: int
 *     }>,
 *     pendingExtends: array<int, array{target: string, source: string, context: string, optional: bool, priority: int}>,
 *     selectorContexts: array<string, array<string, true>>,
 *     partLineBreaks: array<string, bool>,
 *     ruleStack: array<int, int>,
 *     ruleCount: int,
 *     extendSequence: int
 * }
 *
 * @psalm-import-type BoxMeta from ExtendsResolver
 * @psalm-import-type ExtensionStore from ExtendsResolver
 */
final readonly class ExtendsGraphResolver
{
    private const int MAX_DEPTH = 20;

    private const string ROOT_ID = '';

    /**
     * @param Closure(): ExtendsState $extendsState
     * @param Closure(string, string, string, string, RootNode): void $prefetchModule
     * @param Closure(CompilationSession, Closure(ExtendsResolver, RootNode, Environment, string): void): array{ExtendsResolver, Module} $createCollectionServices
     */
    public function __construct(
        private Closure $extendsState,
        private Closure $prefetchModule,
        private LoaderInterface $loader,
        private CompilerFrontend $frontend,
        private ExtendsResolver $extends,
        private Closure $createCollectionServices,
    ) {}

    public function finalize(
        RootNode $rootAst,
        ?string $importDirectory,
        bool $rootHasExtends = false,
    ): void {
        $state    = ($this->extendsState)();
        $snapshot = $this->captureCollection($state);

        try {
            $graph = $this->buildGraph(
                $rootAst,
                $rootHasExtends || $snapshot['events'] !== [],
                $importDirectory,
                $state,
                $snapshot,
            );
        } finally {
            $this->restoreCollection($state, $snapshot);
        }

        if ($graph === null) {
            $this->extends->finalizeCollectedExtends();

            return;
        }

        if ($graph['upstream'] === [] && $graph['loadCssRoots'] === [] && $this->collectImportChain(
            $rootAst,
            $graph,
            $state,
            $snapshot,
        )) {
            return;
        }

        $rootBuilt = $this->extends->buildExtensionStore();
        $rootStore = $rootBuilt['store'];
        $stores    = $graph['stores'];
        $metas     = $graph['metas'];

        $stores[self::ROOT_ID] = $rootStore;
        $metas[self::ROOT_ID]  = $rootBuilt['meta'];

        $branches     = $this->resolveImportBranches($graph);
        $useReachable = $this->transitiveClosure(
            self::ROOT_ID,
            $graph['upstream'],
            [],
        );

        foreach (array_keys($graph['loadCssRoots']) as $target) {
            $inUseReachable = isset($useReachable[$target]);
            $hasOwnExtends  = isset($graph['stores'][$target]) && $graph['stores'][$target]['extensions'] !== [];

            if (! $inUseReachable && ! $hasOwnExtends) {
                continue;
            }

            if (isset($branches[$target]) || ! isset($graph['stores'][$target])) {
                continue;
            }

            $nodes     = $this->transitiveClosure(
                $target,
                $graph['upstream'],
                $graph['importEdges'],
            );
            $upstream  = [];
            $exclusive = [];

            foreach ($nodes as $moduleId => $_) {
                if (! isset($useReachable[$moduleId])) {
                    $exclusive[$moduleId] = true;
                }

                $edges = $graph['upstream'][$moduleId] ?? [];

                foreach ($graph['importEdges'][$moduleId] ?? [] as $dependency => $__) {
                    $edges[$dependency] = true;
                }

                foreach ($edges as $dependency => $__) {
                    if (isset($nodes[$dependency])) {
                        $upstream[$moduleId][$dependency] = true;
                    }
                }
            }

            $branches[$target] = [
                'nodes'     => $nodes,
                'upstream'  => $upstream,
                'post'      => $this->collectBranchOrder($target, $upstream),
                'exclusive' => $exclusive,
                'ancestors' => [],
            ];
        }

        $skip = [];

        foreach ($branches as $branch) {
            foreach ($branch['exclusive'] as $moduleId => $_) {
                $skip[$moduleId] = true;
            }
        }

        $branchStores = [];

        foreach ($branches as $branchRoot => $branch) {
            foreach ($branch['nodes'] as $moduleId => $_) {
                $branchStores[$branchRoot][$moduleId] = $graph['stores'][$moduleId];
            }
        }

        $rootHasOwnExtensions = $rootStore['extensions'] !== [];

        foreach ($this->collectRootDirectChain($graph) as $moduleId) {
            if ($graph['stores'][$moduleId]['extensions'] !== []) {
                $this->extends->addForeignExtensionsToStore(
                    $stores[self::ROOT_ID],
                    [$graph['stores'][$moduleId]],
                );

                $rootHasOwnExtensions = true;
            }
        }

        $this->propagateExtensions(
            $stores,
            $graph['upstream'],
            array_reverse([...$graph['post'], self::ROOT_ID]),
            $skip,
        );

        foreach ($graph['asts'] as $moduleId => $_) {
            $materialized = $this->extends->materializeExtensionStore(
                $stores[$moduleId],
                $metas[$moduleId],
            );

            $state->moduleScopes[$moduleId] = [
                'extendMap'        => $materialized['extendMap'],
                'selectorContexts' => $graph['contexts'][$moduleId],
                'partLineBreaks'   => $graph['breaks'][$moduleId],
                'boxes'            => $materialized['boxes'],
            ];
        }

        foreach ($branches as $branchRoot => $branch) {
            $branchStore = $branchStores[$branchRoot];

            $inheritedStores = [];

            foreach ($branch['ancestors'] as $ancestorId) {
                $inheritedStores[] = $graph['stores'][$ancestorId];
            }

            $this->extends->addForeignExtensionsToStore(
                $branchStore[$branchRoot],
                $inheritedStores,
            );

            $this->propagateExtensions(
                $branchStore,
                $branch['upstream'],
                array_reverse($branch['post']),
            );

            foreach ($branch['nodes'] as $moduleId => $_) {
                $materialized = $this->extends->materializeExtensionStore(
                    $branchStore[$moduleId],
                    $metas[$moduleId],
                );

                $state->moduleScopesImport[$branchRoot][$moduleId] = [
                    'extendMap'        => $materialized['extendMap'],
                    'selectorContexts' => $graph['contexts'][$moduleId],
                    'partLineBreaks'   => $graph['breaks'][$moduleId],
                    'boxes'            => $materialized['boxes'],
                ];
            }
        }

        if ($snapshot['events'] === [] && ! $rootHasOwnExtensions) {
            $this->extends->finalizeCollectedExtends();

            return;
        }

        $this->extends->applyExtensionStore($stores[self::ROOT_ID], $metas[self::ROOT_ID]);
    }

    /**
     * @param ModuleGraph $graph
     * @param CollectionSnapshot $snapshot
     */
    private function collectImportChain(
        RootNode $rootAst,
        array $graph,
        ExtendsState $state,
        array $snapshot,
    ): bool {
        $inlined  = [];
        $children = $this->inlineImportChildren($rootAst, self::ROOT_ID, $graph, $inlined);

        if ($children === null || array_diff_key($graph['asts'], $inlined) !== []) {
            return false;
        }

        $state->resetCollection();

        try {
            $this->extends->collectExtends(
                new RootNode($children),
                new Environment(),
                evaluateRootVariables: true,
            );
            $this->extends->finalizeCollectedExtends();
        } catch (Throwable) {
            $this->restoreCollection($state, $snapshot);

            return false;
        }

        return true;
    }

    /**
     * @param ModuleGraph $graph
     * @param array<string, true> $inlined
     * @param array<string, true> $ancestors
     * @return array<int, AstNode>|null
     */
    private function inlineImportChildren(
        RootNode $ast,
        string $moduleId,
        array $graph,
        array &$inlined,
        array $ancestors = [],
    ): ?array {
        $children = [];

        foreach ($ast->children as $child) {
            if ($child instanceof UseNode || $child instanceof ForwardNode) {
                return null;
            }

            if (! $child instanceof ImportNode) {
                $children[] = $child;

                continue;
            }

            foreach ($child->imports as $import) {
                $resolved = ModuleUrl::classifyImport($import);

                if ($resolved['type'] !== 'sass') {
                    continue;
                }

                /** @var array{type: 'sass', path: string} $resolved */
                $target    = $graph['importTargets'][$moduleId][$resolved['path']] ?? '';
                $importAst = $graph['asts'][$target] ?? null;

                if ($importAst === null || isset($ancestors[$target]) || count(
                    $ancestors,
                ) >= self::MAX_DEPTH) {
                    return null;
                }

                if (isset($inlined[$target]) && ModuleUrl::isImportOnly($target)) {
                    continue;
                }

                $inlined[$target] = true;
                $importedChildren = $this->inlineImportChildren(
                    $importAst,
                    $target,
                    $graph,
                    $inlined,
                    $ancestors + [$target => true],
                );

                if ($importedChildren === null) {
                    return null;
                }

                array_push($children, ...$importedChildren);
            }
        }

        return $children;
    }

    /**
     * @param CollectionSnapshot $rootSnapshot
     * @return ModuleGraph|null
     */
    private function buildGraph(
        RootNode $rootAst,
        bool $rootHasExtends,
        ?string $importDirectory,
        ExtendsState $state,
        array &$rootSnapshot,
    ): ?array {
        /** @var ModuleGraph $graph */
        $graph = [
            'post'         => [],
            'seen'         => [],
            'upstream'     => [],
            'importEdges'  => [],
            'importTargets' => [],
            'loadCssRoots' => [],
            'asts'         => [],
            'stores'       => [],
            'metas'        => [],
            'contexts'     => [],
            'breaks'       => [],
            'hasExtend'    => $rootHasExtends,
        ];

        try {
            $this->visitDependencies(self::ROOT_ID, $rootAst, 0, $graph, $importDirectory);
        } catch (Throwable) {
            $this->collectRootWithoutModules($rootAst, $rootHasExtends, $state, $rootSnapshot);

            return null;
        }

        if (! $graph['hasExtend']) {
            return null;
        }

        $hasModules = $graph['upstream'] !== [] || $graph['loadCssRoots'] !== [];

        foreach ($rootAst->children as $child) {
            $hasModules = $hasModules || $child instanceof UseNode || $child instanceof ForwardNode;
        }

        if ($hasModules) {
            $moduleGraph = $graph;

            try {
                $this->collectModuleGraph(
                    $rootAst,
                    $moduleGraph,
                    $rootSnapshot,
                    $importDirectory,
                );

                return $moduleGraph['asts'] === [] ? null : $moduleGraph;
            } catch (Throwable) {
                // Keep dependency errors for the regular compiler pass.
            }
        }

        $this->collectRootWithoutModules($rootAst, $rootHasExtends, $state, $rootSnapshot);

        if ($graph['asts'] === []) {
            return null;
        }

        $imports       = $this->transitiveClosure(
            self::ROOT_ID,
            $graph['importEdges'],
            [],
        );
        $importEnv     = new Environment();
        $failedModules = [];

        $this->extends->seedCollectionScope($rootAst, $importEnv);

        foreach ($graph['post'] as $moduleId) {
            $sharesImportScope = isset($imports[$moduleId]);
            $env               = $sharesImportScope ? $importEnv : new Environment();

            try {
                $collected = $this->collectModuleStore(
                    $graph['asts'][$moduleId],
                    $env,
                    $state,
                    $sharesImportScope,
                );
            } catch (Throwable) {
                $failedModules[$moduleId] = true;

                continue;
            }

            $graph['stores'][$moduleId]   = $collected['store'];
            $graph['metas'][$moduleId]    = $collected['meta'];
            $graph['contexts'][$moduleId] = $collected['contexts'];
            $graph['breaks'][$moduleId]   = $collected['breaks'];
        }

        if ($failedModules !== []) {
            $this->dropModules($graph, $failedModules);
        }

        return $graph['asts'] === [] ? null : $graph;
    }

    /** @param CollectionSnapshot $rootSnapshot */
    private function collectRootWithoutModules(
        RootNode $rootAst,
        bool $rootHasExtends,
        ExtendsState $state,
        array &$rootSnapshot,
    ): void {
        if ($rootHasExtends && $rootSnapshot['events'] === []) {
            $this->extends->collectExtends($rootAst, new Environment());

            $rootSnapshot = $this->captureCollection($state);
        }
    }

    /**
     * @param ModuleGraph $graph
     * @param CollectionSnapshot $rootSnapshot
     */
    private function collectModuleGraph(
        RootNode $rootAst,
        array &$graph,
        array &$rootSnapshot,
        ?string $importDirectory,
    ): void {
        $session = new CompilationSession();
        $state   = $session->outputState->extends;
        $active  = [];

        $session->moduleState->importDirectory = $importDirectory;

        $collect = function (
            ExtendsResolver $resolver,
            RootNode $ast,
            Environment $env,
            string $moduleId,
        ) use ($state, &$graph, &$rootSnapshot, &$active): void {
            // Psalm widens literal true values in arrays captured by reference.
            /** @var ModuleGraph $graph */
            /** @var CollectionSnapshot $rootSnapshot */

            if (isset($active[$moduleId])) {
                throw ModuleResolutionException::circularDependency($moduleId);
            }

            $active[$moduleId] = true;
            $saved             = $this->captureCollection($state);

            try {
                $state->resetCollection();
                $resolver->collectExtends($ast, $env, true);

                if ($moduleId === self::ROOT_ID) {
                    $rootSnapshot = $this->captureCollection($state);

                    return;
                }

                $built = $resolver->buildExtensionStore();

                $graph['stores'][$moduleId]   = $built['store'];
                $graph['metas'][$moduleId]    = $built['meta'];
                $graph['contexts'][$moduleId] = $state->selectorContexts;
                $graph['breaks'][$moduleId]   = $state->partLineBreaks;
            } finally {
                $this->restoreCollection($state, $saved);
                unset($active[$moduleId]);
            }
        };

        [$resolver, $module] = ($this->createCollectionServices)($session, $collect);
        $collect($resolver, $rootAst, new Environment(
            keywordAccess: $session->keywordAccess,
        ), self::ROOT_ID);

        $failedModules = [];

        foreach ($graph['post'] as $moduleId) {
            if (isset($graph['stores'][$moduleId])) {
                continue;
            }

            try {
                $module->loadAndEvaluateModule($moduleId);
            } catch (Throwable) {
                $failedModules[$moduleId] = true;
            }
        }

        if ($failedModules !== []) {
            $this->dropModules($graph, $failedModules);
        }
    }

    /**
     * @param ModuleGraph $graph
     * @param-out ModuleGraph $graph
     * @param array<string, true> $failedModules
     */
    private function dropModules(array &$graph, array $failedModules): void
    {
        $graph['asts']         = array_diff_key($graph['asts'], $failedModules);
        $graph['post']         = array_values(
            array_diff($graph['post'], array_keys($failedModules)),
        );
        $graph['loadCssRoots'] = array_diff_key($graph['loadCssRoots'], $failedModules);

        foreach (['upstream', 'importEdges'] as $edgeKind) {
            $edges = [];

            foreach ($graph[$edgeKind] as $from => $targets) {
                if (isset($failedModules[$from])) {
                    continue;
                }

                $remaining = array_diff_key($targets, $failedModules);

                if ($remaining !== []) {
                    $edges[$from] = $remaining;
                }
            }

            $graph[$edgeKind] = $edges;
        }
    }

    /**
     * @param ModuleGraph $graph
     * @param-out ModuleGraph $graph
     */
    private function visitDependencies(
        string $moduleId,
        RootNode $ast,
        int $depth,
        array &$graph,
        ?string $importDirectory,
    ): void {
        if ($depth > self::MAX_DEPTH) {
            return;
        }

        foreach ($this->moduleDependencies(
            $ast,
            $importDirectory,
        ) as [$path, $fromImport, $isLoadCss]) {
            $file = $this->tryLoad($path, $fromImport, $importDirectory);

            if ($file === null) {
                continue;
            }

            $dependency = $file->path;

            if ($isLoadCss) {
                if ($moduleId === self::ROOT_ID) {
                    $graph['loadCssRoots'][$dependency] = true;
                }
            } elseif (! $fromImport) {
                $graph['upstream'][$moduleId][$dependency] = true;
            } else {
                $graph['importEdges'][$moduleId][$dependency] = true;
                $graph['importTargets'][$moduleId][$path]     = $dependency;
            }

            if (isset($graph['seen'][$dependency])) {
                if (! $fromImport) {
                    ($this->prefetchModule)(
                        $moduleId,
                        $path,
                        $dependency,
                        $file->content,
                        $graph['asts'][$dependency],
                    );
                }

                continue;
            }

            $graph['seen'][$dependency] = true;

            $syntax = SyntaxDetector::detect($dependency, $file->content);

            $dependencyAst = $this->frontend->parse($file->content, $syntax, $file->path)->ast;

            $graph['asts'][$dependency] = $dependencyAst;

            if (! $fromImport) {
                ($this->prefetchModule)(
                    $moduleId,
                    $path,
                    $dependency,
                    $file->content,
                    $dependencyAst,
                );
            }

            if (str_contains($file->content, '@extend')) {
                $graph['hasExtend'] = true;
            }

            $this->visitDependencies(
                $dependency,
                $dependencyAst,
                $depth + 1,
                $graph,
                dirname($dependency),
            );

            $graph['post'][] = $dependency;
        }
    }

    private function tryLoad(
        string $path,
        bool $fromImport,
        ?string $importDirectory,
    ): ?LoadedFile {
        try {
            return ModulePathResolver::loadFrom(
                $this->loader,
                $path,
                $fromImport,
                $importDirectory,
            );
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{0: string, 1: bool, 2: bool}>
     */
    private function moduleDependencies(RootNode $ast, ?string $importDirectory): array
    {
        $paths = [];
        $seen  = [];

        $this->collectModuleDependencies($ast->children, $paths, $seen, $importDirectory);

        return $paths;
    }

    /**
     * @param array<int, AstNode> $children
     * @param list<array{0: string, 1: bool, 2: bool}> $paths
     * @param array<string, true> $seen
     */
    private function collectModuleDependencies(
        array $children,
        array &$paths,
        array &$seen,
        ?string $importDirectory,
    ): void {
        foreach ($children as $child) {
            if ($child instanceof IncludeNode) {
                if ($this->isLoadCssInclude($child)) {
                    $target = $this->resolveLoadCssTarget($child, $importDirectory);

                    if ($target !== null && ! isset($seen[$target])) {
                        $seen[$target] = true;
                        $paths[]       = [$target, false, true];
                    }
                }

                continue;
            }

            if ($child instanceof ImportNode) {
                foreach ($child->imports as $import) {
                    $resolved = ModuleUrl::classifyImport($import);

                    if ($resolved['type'] !== 'sass') {
                        continue;
                    }

                    /** @var array{type: 'sass', path: string} $resolved */
                    $importedPath = $resolved['path'];

                    if (isset($seen[$importedPath])) {
                        continue;
                    }

                    $seen[$importedPath] = true;
                    $paths[]             = [$importedPath, true, false];
                }

                continue;
            }

            if (! $child instanceof UseNode && ! $child instanceof ForwardNode) {
                $this->collectNestedDependencies($child, $paths, $seen, $importDirectory);

                continue;
            }

            if (str_starts_with($child->path, 'sass:') || isset($seen[$child->path])) {
                continue;
            }

            $seen[$child->path] = true;
            $paths[]            = [$child->path, false, false];
        }
    }

    /**
     * @param AstNode $node
     * @param list<array{0: string, 1: bool, 2: bool}> $paths
     * @param array<string, true> $seen
     * @param string|null $importDirectory
     */
    private function collectNestedDependencies(
        AstNode $node,
        array &$paths,
        array &$seen,
        ?string $importDirectory,
    ): void {
        if ($node instanceof RuleNode) {
            $this->collectModuleDependencies($node->children, $paths, $seen, $importDirectory);

            return;
        }

        if ($node instanceof DirectiveNode) {
            if ($node->hasBlock) {
                /** @var array<int, AstNode> $body */
                $body = $node->body;

                $this->collectModuleDependencies($body, $paths, $seen, $importDirectory);
            }

            return;
        }

        if ($node instanceof SupportsNode || $node instanceof AtRootNode) {
            $this->collectModuleDependencies($node->body, $paths, $seen, $importDirectory);

            return;
        }

        if ($node instanceof IfNode) {
            $this->collectModuleDependencies($node->body, $paths, $seen, $importDirectory);

            foreach ($node->elseIfBranches as $branch) {
                $this->collectModuleDependencies(
                    $branch->body,
                    $paths,
                    $seen,
                    $importDirectory,
                );
            }

            $this->collectModuleDependencies($node->elseBody, $paths, $seen, $importDirectory);

            return;
        }

        if (
            $node instanceof EachNode
            || $node instanceof ForNode
            || $node instanceof WhileNode
        ) {
            $this->collectModuleDependencies($node->body, $paths, $seen, $importDirectory);
        }
    }

    private function isLoadCssInclude(IncludeNode $node): bool
    {
        return ($node->namespace === null || $node->namespace === 'meta')
            && $node->name === 'load-css'
            && $node->arguments[0] instanceof StringNode;
    }

    private function resolveLoadCssTarget(IncludeNode $node, ?string $importDirectory): ?string
    {
        /** @var StringNode $first */
        $first = $node->arguments[0];

        return $this->tryLoad($first->value, false, $importDirectory)?->path;
    }

    /**
     * @return array{
     *     store: ExtensionStore,
     *     meta: BoxMeta,
     *     contexts: array<string, array<string, true>>,
     *     breaks: array<string, bool>
     * }
     */
    private function collectModuleStore(
        RootNode $ast,
        Environment $env,
        ExtendsState $state,
        bool $evaluateRootVariables,
    ): array {
        $state->resetCollection();

        $this->extends->collectExtends($ast, $env, $evaluateRootVariables);

        $built = $this->extends->buildExtensionStore();

        return [
            'store'    => $built['store'],
            'meta'     => $built['meta'],
            'contexts' => $state->selectorContexts,
            'breaks'   => $state->partLineBreaks,
        ];
    }

    /**
     * @param ModuleGraph $graph
     * @return array<string, array{nodes: array<string, true>, upstream: array<string, array<string, true>>, post: list<string>, exclusive: array<string, true>, ancestors: list<string>}>
     */
    private function resolveImportBranches(array $graph): array
    {
        $importEdges = $graph['importEdges'];

        if ($importEdges === []) {
            return [];
        }

        $useReachable    = $this->transitiveClosure(
            self::ROOT_ID,
            $graph['upstream'],
            [],
        );
        $branches        = [];
        $seenBranchRoots = [];

        foreach ($importEdges as $children) {
            foreach ($children as $branchRoot => $_) {
                if (isset($seenBranchRoots[$branchRoot])) {
                    continue;
                }

                $seenBranchRoots[$branchRoot] = true;

                if (! isset($graph['upstream'][$branchRoot])) {
                    continue;
                }

                $nodes     = $this->transitiveClosure(
                    $branchRoot,
                    $graph['upstream'],
                    $importEdges,
                );
                $upstream  = [];
                $exclusive = [];

                foreach ($nodes as $moduleId => $__) {
                    if (! isset($useReachable[$moduleId])) {
                        $exclusive[$moduleId] = true;
                    }

                    $edges = $graph['upstream'][$moduleId] ?? [];

                    foreach ($importEdges[$moduleId] ?? [] as $dependency => $___) {
                        $edges[$dependency] = true;
                    }

                    foreach ($edges as $dependency => $___) {
                        if (isset($nodes[$dependency])) {
                            $upstream[$moduleId][$dependency] = true;
                        }
                    }
                }

                $branches[$branchRoot] = [
                    'nodes'     => $nodes,
                    'upstream'  => $upstream,
                    'post'      => $this->collectBranchOrder($branchRoot, $upstream),
                    'exclusive' => $exclusive,
                    'ancestors' => $this->collectImportAncestors(
                        $branchRoot,
                        $importEdges,
                        $useReachable,
                    ),
                ];
            }
        }

        return $branches;
    }

    /**
     * Modules that import $branchRoot (transitively through @import edges) and
     * belong to an enclosing import branch. Their extends apply to the imported
     * content as if it were inlined into the importer.
     *
     * @param array<string, array<string, true>> $importEdges
     * @param array<string, true> $useReachable
     * @return list<string>
     */
    private function collectImportAncestors(
        string $branchRoot,
        array $importEdges,
        array $useReachable,
    ): array {
        $inverse   = [];
        $ancestors = [];
        $visited   = [$branchRoot => true];
        $queue     = [$branchRoot];

        foreach ($importEdges as $importer => $children) {
            foreach ($children as $dependency => $_) {
                $inverse[$dependency][$importer] = true;
            }
        }

        while ($queue !== []) {
            $moduleId = array_shift($queue);

            foreach ($inverse[$moduleId] ?? [] as $importer => $_) {
                if (isset($visited[$importer])) {
                    continue;
                }

                $visited[$importer] = true;

                if (isset($useReachable[$importer])) {
                    continue;
                }

                $ancestors[$importer] = true;
                $queue[]              = $importer;
            }
        }

        return array_keys($ancestors);
    }

    /**
     * Modules reachable from the root through @import edges only. Their extends
     * behave as if they were declared in the root stylesheet.
     *
     * @param ModuleGraph $graph
     * @return list<string>
     */
    private function collectRootDirectChain(array $graph): array
    {
        $chain   = [];
        $visited = [];
        $queue   = [];

        foreach ($graph['importEdges'][self::ROOT_ID] ?? [] as $dependency => $_) {
            if (! isset($visited[$dependency])) {
                $visited[$dependency] = true;
                $queue[]              = $dependency;
            }
        }

        while ($queue !== []) {
            $moduleId = array_shift($queue);

            $chain[] = $moduleId;

            foreach ($graph['importEdges'][$moduleId] ?? [] as $dependency => $_) {
                if (! isset($visited[$dependency])) {
                    $visited[$dependency] = true;
                    $queue[]              = $dependency;
                }
            }
        }

        return $chain;
    }

    /**
     * @param array<string, array<string, true>> $edges
     * @param array<string, array<string, true>> $extraEdges
     * @return array<string, true>
     */
    private function transitiveClosure(string $start, array $edges, array $extraEdges): array
    {
        $visited = [$start => true];
        $queue   = [$start];

        while ($queue !== []) {
            $moduleId = array_shift($queue);

            foreach ($edges[$moduleId] ?? [] as $dependency => $_) {
                if (! isset($visited[$dependency])) {
                    $visited[$dependency] = true;
                    $queue[]              = $dependency;
                }
            }

            foreach ($extraEdges[$moduleId] ?? [] as $dependency => $_) {
                if (! isset($visited[$dependency])) {
                    $visited[$dependency] = true;
                    $queue[]              = $dependency;
                }
            }
        }

        return $visited;
    }

    /**
     * @param array<string, array<string, true>> $upstream
     * @return list<string>
     */
    private function collectBranchOrder(string $branchRoot, array $upstream): array
    {
        $post    = [];
        $visited = [];

        $visit = function (string $moduleId) use (&$visit, &$post, &$visited, $upstream): void {
            if (isset($visited[$moduleId])) {
                return;
            }

            $visited[$moduleId] = true;

            foreach ($upstream[$moduleId] ?? [] as $dependency => $_) {
                $visit($dependency);
            }

            $post[] = $moduleId;
        };

        $visit($branchRoot);

        return $post;
    }

    /**
     * @param array<string, ExtensionStore> $stores
     * @param-out array<string, ExtensionStore> $stores
     * @param array<string, array<string, true>> $upstream
     * @param list<string> $order
     * @param array<string, true> $skip
     */
    private function propagateExtensions(
        array &$stores,
        array $upstream,
        array $order,
        array $skip = [],
    ): void {
        /** @var array<string, list<ExtensionStore>> $downstream */
        $downstream = [];

        foreach ($order as $moduleId) {
            if (! isset($stores[$moduleId]) || isset($skip[$moduleId])) {
                continue;
            }

            if (isset($downstream[$moduleId])) {
                $this->extends->addForeignExtensionsToStore(
                    $stores[$moduleId],
                    $downstream[$moduleId],
                );
            }

            if ($stores[$moduleId]['extensions'] === []) {
                continue;
            }

            foreach ($upstream[$moduleId] ?? [] as $dependency => $_) {
                $downstream[$dependency][] = $stores[$moduleId];
            }
        }
    }

    /**
     * @return CollectionSnapshot
     */
    private function captureCollection(ExtendsState $state): array
    {
        return [
            'events'           => $state->events,
            'pendingExtends'   => $state->pendingExtends,
            'selectorContexts' => $state->selectorContexts,
            'partLineBreaks'   => $state->partLineBreaks,
            'ruleStack'        => $state->ruleStack,
            'ruleCount'        => $state->ruleCount,
            'extendSequence'   => $state->extendSequence,
        ];
    }

    /**
     * @param CollectionSnapshot $snapshot
     */
    private function restoreCollection(ExtendsState $state, array $snapshot): void
    {
        $state->resetCollection();

        $state->events           = $snapshot['events'];
        $state->pendingExtends   = $snapshot['pendingExtends'];
        $state->selectorContexts = $snapshot['selectorContexts'];
        $state->partLineBreaks   = $snapshot['partLineBreaks'];
        $state->ruleStack        = $snapshot['ruleStack'];
        $state->ruleCount        = $snapshot['ruleCount'];
        $state->extendSequence   = $snapshot['extendSequence'];
    }
}
