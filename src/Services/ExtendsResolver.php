<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\EachNode;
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
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorComponent;
use Bugo\SCSS\Selector\SelectorHelper;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\States\ExtendsState;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;
use Closure;

use function array_flip;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function array_reverse;
use function array_slice;
use function array_unique;
use function array_unshift;
use function array_values;
use function count;
use function ctype_alnum;
use function explode;
use function implode;
use function in_array;
use function ltrim;
use function max;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function trim;
use function usort;

/**
 * @psalm-import-type Complex from SelectorTokenizer
 * @psalm-import-type ExtendsBox from ExtendsState
 * @psalm-type Extension=array{extender: Complex, target: string, context: string, optional: bool, priority: int}
 * @psalm-type Extender=array{selector: Complex, original: bool, context: string}
 * @psalm-type ExtensionMap=array<string, array<string, Extension>>
 * @psalm-type BoxMeta=array<int, array{rawParts: array<int, string>, originals: array<int, string>, lineBreaks: array<string, bool>, context: string}>
 * @psalm-type ExtensionStore=array{
 *     selectors: array<string, array<int, true>>,
 *     extensions: ExtensionMap,
 *     byExtender: array<string, list<Extension>>,
 *     contexts: array<int, string>,
 *     sourceSpecificity: array<string, int>,
 *     originals: array<string, true>,
 *     boxOriginals: array<int, array<string, true>>,
 *     boxes: array<int, array<int, Complex>>,
 *     boxLineBreaks: array<int, array<string, true>>,
 *     extenderLineBreaks: array<string, true>
 * }
 */
final readonly class ExtendsResolver
{
    /**
     * @param Closure(): ExtendsState $extendsState
     * @param Closure(): CallableDepth $callableDepth
     */
    public function __construct(
        private Closure $extendsState,
        private Interpolation $interpolation,
        private SelectorTokenizer $tokenizer,
        private NestedSelectorCombiner $nestedSelectors,
        private AstValueEvaluatorInterface $valueEvaluator,
        private FunctionConditionEvaluatorInterface $conditionEvaluator,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private EachLoopBinderInterface $eachLoopBinder,
        private ValueSerializerInterface $valueSerializer,
        private LoopIterator $loopIterator,
        private CallArgumentResolver $callArguments,
        private CallableParameterBinder $parameterBinder,
        private AstValueEvaluatorInterface $defaultValues,
        private Closure $callableDepth,
        private Text $text,
        private ?NodeDispatcherInterface $moduleDispatcher = null,
    ) {}

    public function collectExtends(
        AstNode $node,
        Environment $env,
        bool $evaluateRootVariables = false,
    ): void {
        if ($node instanceof RootNode) {
            $this->collectRootExtends($node, $env, $evaluateRootVariables);

            return;
        }

        if (
            $node instanceof UseNode
            || $node instanceof ForwardNode
            || $node instanceof ImportNode
        ) {
            $this->moduleDispatcher?->compile($node, $env);

            return;
        }

        if ($node instanceof RuleNode) {
            $this->collectRuleExtends($node, $env);

            return;
        }

        if ($node instanceof SupportsNode) {
            $this->collectSupportsExtends($node, $env);

            return;
        }

        if ($node instanceof DirectiveNode) {
            $this->collectDirectiveExtends($node, $env);

            return;
        }

        if ($node instanceof MixinNode) {
            $env->getCurrentScope()->defineMixin(
                $node->name,
                $node->arguments,
                $node->body,
                line: $node->line,
            );

            return;
        }

        if ($node instanceof FunctionDeclarationNode) {
            $env->getCurrentScope()->defineFunction(
                $node->name,
                $node->arguments,
                $node->body,
                line: $node->line,
            );

            return;
        }

        if ($node instanceof IncludeNode) {
            $this->collectIncludeExtends($node, $env);

            return;
        }

        if ($node instanceof ContentNode) {
            $this->collectContentExtends($node, $env);

            return;
        }

        if ($node instanceof IfNode) {
            $this->collectIfExtends($node, $env);

            return;
        }

        if ($node instanceof EachNode) {
            $this->collectEachExtends($node, $env);

            return;
        }

        if ($node instanceof ForNode) {
            $this->collectForExtends($node, $env);

            return;
        }

        if ($node instanceof WhileNode) {
            $this->collectWhileExtends($node, $env);

            return;
        }

        if (! $node instanceof AtRootNode) {
            return;
        }

        $this->collectChildren($node->body, $env);
    }

    public function seedCollectionScope(RootNode $ast, Environment $env): void
    {
        foreach ($ast->children as $child) {
            if ($child instanceof VariableDeclarationNode) {
                $this->recordRootVariable($child, $env);
            } elseif (
                $child instanceof FunctionDeclarationNode
                || $child instanceof MixinNode
            ) {
                $this->collectExtends($child, $env);
            }
        }
    }

    public function finalizeCollectedExtends(): void
    {
        $state = ($this->extendsState)();

        if ($state->events === []) {
            foreach ($state->pendingExtends as [
                'target'   => $target,
                'source'   => $source,
                'context'  => $sourceContext,
                'optional' => $optional,
                'priority' => $priority,
            ]) {
                if (! $this->assertExtendTargetExists($target, $optional)) {
                    continue;
                }

                $this->assertExtendContextIsCompatible($target, $sourceContext);
                $this->registerExtend($target, $source, $priority);
            }

            return;
        }

        $built        = $this->buildExtensionStore();
        $materialized = $this->materializeExtensionStore($built['store'], $built['meta']);

        $state->boxes     = $materialized['boxes'];
        $state->extendMap = $materialized['extendMap'];
    }

    /**
     * @return array{store: ExtensionStore, meta: BoxMeta}
     */
    public function buildExtensionStore(): array
    {
        $state = ($this->extendsState)();

        /** @var ExtensionStore $store */
        $store = [
            'selectors'         => [],
            'extensions'        => [],
            'byExtender'        => [],
            'contexts'          => [],
            'sourceSpecificity' => [],
            'originals'         => [],
            'boxOriginals'      => [],
            'boxes'             => [],
            'boxLineBreaks'     => [],
            'extenderLineBreaks' => [],
        ];

        /** @var BoxMeta $boxMeta */
        $boxMeta = [];

        /** @var array<string, array<string, string>> $extenderContexts */
        $extenderContexts = [];

        foreach ($state->events as $event) {
            if ($event['type'] === 'rule') {
                /** @var array{type: 'rule', boxId: int, rawParts: array<int, string>, resolvedParts: array<int, string>, lineBreaks: array<string, bool>, context: string} $event */
                $boxId = $event['boxId'];

                $boxMeta[$boxId] = [
                    'rawParts'  => $event['rawParts'],
                    'originals' => $event['resolvedParts'],
                    'lineBreaks' => $event['lineBreaks'],
                    'context'   => $event['context'],
                ];

                foreach ($event['lineBreaks'] as $part => $hasBreak) {
                    if ($hasBreak) {
                        $store['boxLineBreaks'][$boxId][$part] = true;
                    }
                }

                $complexes = [];

                foreach ($event['resolvedParts'] as $part) {
                    foreach ($this->tokenizer->parseSelectorList($part) as $complex) {
                        $complexes[] = $complex;
                    }
                }

                $this->addSelectorToStore($store, $boxId, $complexes, $event['context']);

                continue;
            }

            /** @var array{type: 'extend', boxId: int, target: string, context: string, optional: bool, priority: int} $event */
            $this->assertExtendMediaContextIsConsistent($extenderContexts, $store, $event);

            if (! $this->assertExtendTargetExists($event['target'], $event['optional'])) {
                continue;
            }

            $this->addExtensionToStore(
                $store,
                $store['boxes'][$event['boxId']] ?? [],
                $event['target'],
                $event['optional'],
                $event['context'],
                $event['priority'],
                $event['boxId'],
            );
        }

        return ['store' => $store, 'meta' => $boxMeta];
    }

    /**
     * @param ExtensionStore $store
     * @param BoxMeta $meta
     * @return array{boxes: array<int, ExtendsBox>, extendMap: array<string, array<int, array{source: string, priority: int}>>}
     */
    public function materializeExtensionStore(array $store, array $meta): array
    {
        /** @var array<int, ExtendsBox> $boxes */
        $boxes = [];

        foreach ($meta as $boxId => $boxMeta) {
            /** @var list<Complex> $complexes */
            $complexes = array_values($store['boxes'][$boxId] ?? []);

            $trimmed = $this->trimExtendedComplexes(
                $store,
                $complexes,
                fn(array $complex): bool => isset($store['boxOriginals'][$boxId][$this->complexKey(
                    $complex,
                )]),
            );

            $selectors = [];

            foreach ($trimmed as $complex) {
                $selectors[] = $this->complexKey($complex);
            }

            $boxes[$boxId] = [
                'rawParts'           => $boxMeta['rawParts'],
                'selectors'          => $selectors,
                'lineBreaks'         => $store['boxLineBreaks'][$boxId] ?? [],
                'originalLineBreaks' => $boxMeta['lineBreaks'],
                'originals'          => $boxMeta['originals'],
                'context'            => $boxMeta['context'],
            ];
        }

        /** @var array<string, array<int, array{source: string, priority: int}>> $extendMap */
        $extendMap = [];

        foreach ($store['extensions'] as $target => $sources) {
            foreach ($sources as $extension) {
                $extendMap[$target][] = [
                    'source'   => $this->complexKey($extension['extender']),
                    'priority' => $extension['priority'],
                ];
            }
        }

        return ['boxes' => $boxes, 'extendMap' => $extendMap];
    }

    /**
     * @param ExtensionStore $store
     * @param array<int, ExtensionStore> $foreignStores
     */
    public function addForeignExtensionsToStore(array &$store, array $foreignStores): void
    {
        /** @var ExtensionMap $newExtensions */
        $newExtensions = [];

        /** @var list<Extension> $extensionsToExtend */
        $extensionsToExtend = [];

        /** @var array<int, true> $selectorsToExtend */
        $selectorsToExtend = [];

        foreach ($foreignStores as $foreignStore) {
            if ($foreignStore['extensions'] === []) {
                continue;
            }

            $store['extenderLineBreaks'] += $foreignStore['extenderLineBreaks'];

            foreach ($foreignStore['sourceSpecificity'] as $simple => $specificity) {
                $store['sourceSpecificity'][$simple] = $specificity;
            }

            foreach ($foreignStore['extensions'] as $target => $foreignSources) {
                if ($this->isPrivatePlaceholderTarget($target)) {
                    continue;
                }

                $hasExtenders = isset($store['byExtender'][$target]);
                $hasSelectors = isset($store['selectors'][$target]);

                foreach ($store['byExtender'][$target] ?? [] as $extension) {
                    $extensionsToExtend[] = $extension;
                }

                foreach (array_keys($store['selectors'][$target] ?? []) as $boxId) {
                    $selectorsToExtend[$boxId] = true;
                }

                foreach ($foreignSources as $key => $extension) {
                    if (isset($store['extensions'][$target][$key])) {
                        if (! $extension['optional']) {
                            $store['extensions'][$target][$key]['optional'] = false;
                        }
                    } else {
                        $store['extensions'][$target][$key] = $extension;
                    }

                    if ($hasExtenders || $hasSelectors) {
                        $newExtensions[$target][$key] = $store['extensions'][$target][$key];
                    }
                }
            }
        }

        if ($newExtensions === []) {
            return;
        }

        if ($extensionsToExtend !== []) {
            $this->extendExistingExtensionsInStore($store, $extensionsToExtend, $newExtensions);
        }

        if ($selectorsToExtend !== []) {
            $this->extendExistingSelectorsInStore(
                $store,
                array_keys($selectorsToExtend),
                $newExtensions,
            );
        }
    }

    /**
     * @param ExtensionStore $store
     * @param BoxMeta $meta
     */
    public function applyExtensionStore(array $store, array $meta): void
    {
        $state        = ($this->extendsState)();
        $materialized = $this->materializeExtensionStore($store, $meta);

        $state->boxes     = $materialized['boxes'];
        $state->extendMap = $materialized['extendMap'];
    }

    public function registerExtend(string $target, string $source, int $priority = 0): void
    {
        $target = $this->tokenizer->canonicalizeSelectorEscapes(
            $this->tokenizer->normalizeSelectorAttributes(trim($target)),
        );
        $source = $this->tokenizer->canonicalizeSelectorEscapes(
            $this->tokenizer->normalizeSelectorAttributes(trim($source)),
        );

        if ($target === '' || $source === '' || $target === $source) {
            return;
        }

        $state = ($this->extendsState)();

        $state->extendMap[$target] ??= [];
        $state->extendMap[$target][] = [
            'source'   => $source,
            'priority' => $priority,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function extractSimpleExtendTargetSelectors(string $target): array
    {
        $target = $this->tokenizer->canonicalizeSelectorEscapes(
            $this->tokenizer->normalizeSelectorAttributes(trim($target)),
        );

        if ($target === '') {
            return [];
        }

        $targets = $this->splitTopLevelSelectorList($target);

        foreach ($targets as $item) {
            $this->assertSimpleExtendTargetSelector($item);
        }

        return $targets;
    }

    public function applyExtendsToSelector(string $selector): string
    {
        $selector = $this->tokenizer->canonicalizeSelectorEscapes($selector);

        if (! $this->hasCollectedExtends() && ! str_contains($selector, '%')) {
            return $selector;
        }

        $state         = ($this->extendsState)();
        $ownLineBreaks = $this->collectLineBreakMap($selector);

        if ($state->boxes !== []) {
            $parts = $this->splitTopLevelSelectorList($selector);

            foreach ($state->boxes as $box) {
                if (
                    $box['originals'] === $parts
                    && $box['originalLineBreaks'] === $ownLineBreaks
                ) {
                    return $this->joinSelectorListWithLineBreaks(
                        $this->renderBoxSelectors($box['selectors']),
                        $ownLineBreaks,
                        $box['lineBreaks'],
                    );
                }
            }

            foreach ($state->boxes as $box) {
                if (in_array($selector, $box['selectors'], true)) {
                    return $selector;
                }
            }
        }

        $parts  = SelectorHelper::splitList($selector, false);
        $result = [];
        $exact  = [];
        $breaks = [];

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            $part = $this->tokenizer->normalizeSelectorAttributes($part);

            $isPlaceholderPart = str_contains($part, '%');

            if (! $isPlaceholderPart) {
                $result[] = $part;
                $exact[]  = $part;
            }

            $partKey      = $this->canonicalBreakKey($part);
            $hasLineBreak = $ownLineBreaks[$partKey] ?? $state->partLineBreaks[$partKey] ?? false;

            foreach ($this->applyExtendsIncrementally($part) as $candidate) {
                if (str_contains($candidate, '%')) {
                    continue;
                }

                $result[] = $candidate;

                if ($hasLineBreak) {
                    $breaks[$this->canonicalBreakKey($candidate)] = true;
                }
            }

            if ($isPlaceholderPart) {
                $cleaned = $this->stripPseudoPlaceholdersFromPart($part);

                if ($cleaned !== null && $cleaned !== '') {
                    $result[] = $cleaned;
                    $exact[]  = $cleaned;

                    if ($hasLineBreak) {
                        $breaks[$this->canonicalBreakKey($cleaned)] = true;
                    }
                }
            }
        }

        $unique      = array_values(array_unique($result));
        $uniqueExact = array_values(array_unique($exact));

        return $this->joinSelectorListWithLineBreaks(
            $this->trimRedundantSelectors($unique, $uniqueExact),
            $ownLineBreaks,
            $breaks,
        );
    }

    public function hasCollectedExtends(): bool
    {
        $state = ($this->extendsState)();

        return $state->extendMap !== []
            || $state->pendingExtends !== []
            || $state->selectorContexts !== []
            || $state->boxes !== [];
    }

    /**
     * @param ExtensionStore $store
     * @param array<int, Complex> $complexes
     */
    private function addSelectorToStore(
        array &$store,
        int $boxId,
        array $complexes,
        string $context,
    ): void {
        $isInvisible = true;

        foreach ($complexes as $complex) {
            if (! $this->isComplexInvisible($complex)) {
                $isInvisible = false;

                break;
            }
        }

        if (! $isInvisible) {
            foreach ($complexes as $complex) {
                $key = $this->complexKey($complex);

                $store['originals'][$key]            = true;
                $store['boxOriginals'][$boxId][$key] = true;
            }
        }

        $extended = $store['extensions'] === []
            ? $complexes
            : ($this->extendComplexListInStore(
                $store,
                $complexes,
                $store['extensions'],
                $context,
                $boxId,
            ) ?? $complexes);

        $store['boxes'][$boxId]    = $extended;
        $store['contexts'][$boxId] = $context;

        $this->registerBoxSelectors($store, $extended, $boxId);
    }

    /**
     * @param ExtensionStore $store
     * @param array<int, Complex> $complexes
     */
    private function registerBoxSelectors(array &$store, array $complexes, int $boxId): void
    {
        foreach ($complexes as $complex) {
            foreach ($complex as $component) {
                foreach ($this->tokenizer->tokenizeCompound($component->sel) as $simple) {
                    $store['selectors'][$simple][$boxId] = true;

                    $pseudo = $this->tokenizer->parsePseudoToken($simple);

                    if ($pseudo !== null && $pseudo['selector'] !== null) {
                        $innerComplexes = $this->tokenizer->parseSelectorList(
                            $pseudo['selector'],
                        );
                        $this->registerBoxSelectors($store, $innerComplexes, $boxId);
                    }
                }
            }
        }
    }

    /**
     * @param ExtensionStore $store
     * @param array<int, Complex> $extenderComplexes
     */
    private function addExtensionToStore(
        array &$store,
        array $extenderComplexes,
        string $target,
        bool $optional,
        string $context,
        int $priority,
        int $boxId,
    ): void {
        $selectorsForTarget = $store['selectors'][$target] ?? null;
        $hadExistingExtensions = isset($store['byExtender'][$target]);

        $store['extensions'][$target] ??= [];

        $sources = & $store['extensions'][$target];

        /** @var array<string, Extension> $newExtensions */
        $newExtensions = [];

        foreach ($extenderComplexes as $extender) {
            if ($this->isUselessComplex($extender)) {
                continue;
            }

            $key = $this->complexKey($extender);

            if (isset($store['boxLineBreaks'][$boxId][$key])) {
                $store['extenderLineBreaks'][$key] = true;
            }

            if (isset($sources[$key])) {
                if (! $optional) {
                    $sources[$key]['optional'] = false;
                }

                continue;
            }

            $extension = [
                'extender' => $extender,
                'target'   => $target,
                'context'  => $context,
                'optional' => $optional,
                'priority' => $priority,
            ];

            $sources[$key] = $extension;

            foreach ($this->simpleSelectorsRecursive($extender) as $simple) {
                $store['byExtender'][$simple][] = $extension;

                $store['sourceSpecificity'][$simple] ??= $this->structuralSpecificity(
                    $extender,
                );
            }

            if ($selectorsForTarget !== null || $hadExistingExtensions) {
                $newExtensions[$key] = $extension;
            }
        }

        $existingExtensions = $store['byExtender'][$target] ?? [];

        if ($newExtensions === []) {
            return;
        }

        /** @var ExtensionMap $newExtensionsByTarget */
        $newExtensionsByTarget = [$target => $newExtensions];

        if ($existingExtensions !== []) {
            foreach (
                $this->extendExistingExtensionsInStore(
                    $store,
                    $existingExtensions,
                    $newExtensionsByTarget,
                ) as $additionalTarget => $map
            ) {
                foreach ($map as $key => $extension) {
                    $newExtensionsByTarget[$additionalTarget][$key] = $extension;
                }
            }
        }

        if ($selectorsForTarget !== null) {
            $this->extendExistingSelectorsInStore(
                $store,
                array_keys($selectorsForTarget),
                $newExtensionsByTarget,
            );
        }
    }

    /**
     * @param ExtensionStore $store
     * @param list<Extension> $extensions
     * @param ExtensionMap $newExtensions
     * @return ExtensionMap
     */
    private function extendExistingExtensionsInStore(
        array &$store,
        array $extensions,
        array $newExtensions,
    ): array {
        /** @var ExtensionMap $additional */
        $additional = [];

        foreach ($extensions as $extension) {
            $target = $extension['target'];

            if (! isset($store['extensions'][$target])) {
                continue;
            }

            $effectiveNewExtensions = $this->excludeExtensionsContainingOwnTarget(
                $newExtensions,
            ) ?? $newExtensions;

            $extendedExtender = $this->extendSingleComplex(
                $store,
                $extension['extender'],
                $effectiveNewExtensions,
                $extension['context'],
            );

            if ($extendedExtender === null) {
                continue;
            }

            $start = 0;

            if ($this->complexKey($extendedExtender[0]) === $this->complexKey(
                $extension['extender'],
            )) {
                $start = 1;
            }

            $count = count($extendedExtender);

            for ($i = $start; $i < $count; $i++) {
                $variant    = $extendedExtender[$i];
                $variantKey = $this->complexKey($variant);

                $withExtender             = $extension;
                $withExtender['extender'] = $variant;

                if (isset($store['extensions'][$target][$variantKey])) {
                    $store['extensions'][$target][$variantKey]['optional']
                        = $store['extensions'][$target][$variantKey]['optional'] && $withExtender['optional'];

                    continue;
                }

                $store['extensions'][$target][$variantKey] = $withExtender;

                foreach ($variant as $component) {
                    foreach ($this->tokenizer->tokenizeCompound($component->sel) as $simple) {
                        $store['byExtender'][$simple][] = $withExtender;
                    }
                }

                if (isset($newExtensions[$target])) {
                    $additional[$target][$variantKey] = $withExtender;
                }
            }
        }

        return $additional;
    }

    /**
     * @param ExtensionMap $newExtensions
     * @return ExtensionMap|null
     */
    private function excludeExtensionsContainingOwnTarget(array $newExtensions): ?array
    {
        $filtered = null;

        foreach ($newExtensions as $target => $map) {
            foreach ($map as $key => $extension) {
                if (! in_array(
                    $target,
                    $this->simpleSelectorsRecursive($extension['extender']),
                    true,
                )) {
                    continue;
                }

                $filtered ??= $newExtensions;

                unset($filtered[$target][$key]);
            }
        }

        return $filtered;
    }

    /**
     * @param ExtensionStore $store
     * @param list<int> $boxIds
     * @param ExtensionMap $newExtensions
     */
    private function extendExistingSelectorsInStore(
        array &$store,
        array $boxIds,
        array $newExtensions,
    ): void {
        foreach ($boxIds as $boxId) {
            $oldValue = $store['boxes'][$boxId] ?? [];
            $context  = $store['contexts'][$boxId] ?? '';

            $newValue = $this->extendComplexListInStore(
                $store,
                $oldValue,
                $newExtensions,
                $context,
                $boxId,
            );

            if ($newValue === null) {
                continue;
            }

            $store['boxes'][$boxId] = $newValue;

            $this->registerBoxSelectors($store, $newValue, $boxId);
        }
    }

    /**
     * @param ExtensionStore $store
     * @param array<int, Complex> $list
     * @param ExtensionMap $extensionsMap
     * @return array<int, Complex>|null
     */
    private function extendComplexListInStore(
        array &$store,
        array $list,
        array $extensionsMap,
        string $context,
        ?int $boxId = null,
    ): ?array {
        $extended  = null;
        $unchanged = [];

        foreach ($list as $complex) {
            $result = $this->extendSingleComplex(
                $store,
                $complex,
                $extensionsMap,
                $context,
                $boxId,
            );

            if ($result === null) {
                if ($extended !== null) {
                    $extended[] = $complex;
                } else {
                    $unchanged[] = $complex;
                }

                continue;
            }

            $extended ??= $unchanged;

            foreach ($result as $item) {
                $extended[] = $item;
            }
        }

        if ($extended === null) {
            return null;
        }

        return $extended;
    }

    /**
     * @param ExtensionStore $store
     * @param Complex $complex
     * @param ExtensionMap $extensionsMap
     * @param string $context
     * @return array<int, Complex>|null
     */
    private function extendSingleComplex(
        array &$store,
        array $complex,
        array $extensionsMap,
        string $context,
        ?int $boxId = null,
    ): ?array {
        $lead = $complex[0]->lead ?? '';

        if ($this->countCombinatorWords($lead) > 1) {
            return null;
        }

        $key        = $this->complexKey($complex);
        $isOriginal = $boxId === null
            ? isset($store['originals'][$key])
            : isset($store['boxOriginals'][$boxId][$key]);

        /** @var list<list<Complex>>|null $extendedNotExpanded */
        $extendedNotExpanded = null;

        $componentCount = count($complex);

        for ($i = 0; $i < $componentCount; $i++) {
            $component = $complex[$i];
            $extended  = $this->extendCompoundComponent(
                $store,
                $component,
                $extensionsMap,
                $context,
                $isOriginal,
            );

            if ($extended === null) {
                if ($extendedNotExpanded !== null) {
                    $extendedNotExpanded[] = [[
                        new SelectorComponent($component->sel, $component->comb),
                    ]];
                }
            } elseif ($extendedNotExpanded !== null) {
                $extendedNotExpanded[] = $extended;
            } elseif ($i !== 0) {
                $extendedNotExpanded = [[array_slice($complex, 0, $i)], $extended];
            } elseif ($lead === '') {
                $extendedNotExpanded = [$extended];
            } else {
                $filtered = [];

                foreach ($extended as $newComplex) {
                    $newLead = $newComplex[0]->lead ?? '';

                    if ($newLead === '' || $newLead === $lead) {
                        $newComplex[0] = new SelectorComponent(
                            $newComplex[0]->sel,
                            $newComplex[0]->comb,
                            $lead,
                        );
                        $filtered[]    = $newComplex;
                    }
                }

                $extendedNotExpanded = [$filtered];
            }
        }

        if ($extendedNotExpanded === null) {
            return null;
        }

        $result = [];
        $first  = true;

        $sourceHasLineBreak = $boxId === null
            ? isset($store['extenderLineBreaks'][$key])
            : isset($store['boxLineBreaks'][$boxId][$key]);

        foreach ($this->tokenizer->paths($extendedNotExpanded) as $path) {
            $hasLineBreak = $sourceHasLineBreak;
            $pathIsOriginal = count($path) === 1 && isset($store['originals'][$this->complexKey(
                $path[0],
            )]);

            if (! $hasLineBreak && $store['extenderLineBreaks'] !== []) {
                foreach ($path as $part) {
                    if (isset($store['extenderLineBreaks'][$this->complexKey($part)])) {
                        $hasLineBreak = true;

                        break;
                    }
                }
            }

            foreach ($this->tokenizer->weave($path) as $output) {
                if ($hasLineBreak) {
                    if ($boxId === null) {
                        $store['extenderLineBreaks'][$this->complexKey($output)] = true;
                    } else {
                        $store['boxLineBreaks'][$boxId][$this->complexKey($output)] = true;
                    }
                }

                if (($first && $isOriginal) || $pathIsOriginal) {
                    $outputKey = $this->complexKey($output);

                    $store['originals'][$outputKey] = true;

                    if ($boxId !== null) {
                        $store['boxOriginals'][$boxId][$outputKey] = true;
                    }
                }

                $first = false;

                $result[] = $output;
            }
        }

        return $result;
    }

    /**
     * @param ExtensionStore $store
     * @param SelectorComponent $component
     * @param ExtensionMap $extensionsMap
     * @param string $context
     * @param bool $inOriginal
     * @return array<int, Complex>|null
     */
    private function extendCompoundComponent(
        array &$store,
        SelectorComponent $component,
        array $extensionsMap,
        string $context,
        bool $inOriginal,
    ): ?array {
        $simples = $this->tokenizer->tokenizeCompound($component->sel);

        /** @var list<list<Extender>>|null $options */
        $options = null;

        foreach ($simples as $index => $simple) {
            $extended = $this->extendSimpleSelector($store, $simple, $extensionsMap, $context);

            if ($extended === null) {
                if ($options !== null) {
                    $options[] = [$this->extenderForSimple($simple)];
                }
            } else {
                if ($options === null) {
                    $options = [];

                    if ($index !== 0) {
                        $options[] = [
                            $this->extenderForCompound(array_slice($simples, 0, $index)),
                        ];
                    }
                }

                foreach ($extended as $choiceGroup) {
                    $options[] = $choiceGroup;
                }
            }
        }

        if ($options === null) {
            return null;
        }

        if (count($options) === 1) {
            /** @var list<Complex>|null $result */
            $result = null;

            foreach ($options[0] as $extender) {
                $this->assertExtensionMediaContext($extender, $context);

                $candidate = $this->withAdditionalCombinators(
                    $extender['selector'],
                    $component->comb,
                );

                if ($this->isUselessComplex($candidate)) {
                    continue;
                }

                $result[] = $candidate;
            }

            return $result;
        }

        $paths     = $this->tokenizer->paths($options);
        $firstPath = $paths[0];

        $originalTokens = [];

        foreach ($firstPath as $extender) {
            $lastComponent = $extender['selector'][count($extender['selector']) - 1];

            foreach ($this->tokenizer->tokenizeCompound($lastComponent->sel) as $token) {
                if ($token !== '') {
                    $originalTokens[] = $token;
                }
            }
        }

        /** @var list<Complex> $result */
        $result = [[new SelectorComponent(implode('', $originalTokens), $component->comb)]];

        foreach (array_slice($paths, 1) as $path) {
            $unified = $this->unifyExtenderPath($path, $context);

            if ($unified === null) {
                continue;
            }

            foreach ($unified as $unifiedComplex) {
                $withCombinators = $this->withAdditionalCombinators(
                    $unifiedComplex,
                    $component->comb,
                );

                if (! $this->isUselessComplex($withCombinators)) {
                    $result[] = $withCombinators;
                }
            }
        }

        $originalKey = $this->complexKey($result[0]);

        return $this->trimExtendedComplexes(
            $store,
            $result,
            fn(array $complex): bool => $inOriginal && $this->complexKey(
                $complex,
            ) === $originalKey,
        );
    }

    /**
     * @param list<Extender> $path
     * @return array<int, Complex>|null
     */
    private function unifyExtenderPath(array $path, string $context): ?array
    {
        /** @var list<Complex> $toUnify */
        $toUnify        = [];
        $originalTokens = null;

        foreach ($path as $extender) {
            if ($extender['original']) {
                $lastComponent = $extender['selector'][count($extender['selector']) - 1];

                foreach ($this->tokenizer->tokenizeCompound($lastComponent->sel) as $token) {
                    if ($token !== '') {
                        $originalTokens[] = $token;
                    }
                }
            } else {
                if ($this->isUselessComplex($extender['selector'])) {
                    return null;
                }

                $toUnify[] = $extender['selector'];
            }
        }

        if ($originalTokens !== null) {
            array_unshift($toUnify, [new SelectorComponent(implode('', $originalTokens), '')]);
        }

        $complexes = $this->unifyComplexList($toUnify);

        if ($complexes === null) {
            return null;
        }

        foreach ($path as $extender) {
            $this->assertExtensionMediaContext($extender, $context);
        }

        return $complexes;
    }

    /**
     * @param list<Complex> $complexes
     * @return list<Complex>|null
     */
    private function unifyComplexList(array $complexes): ?array
    {
        $lead     = '';
        $trailing = '';
        $base     = null;

        foreach ($complexes as $complex) {
            $complexLead = $complex[0]->lead ?? '';

            if (count($complex) === 1 && $complexLead !== '') {
                if ($lead === '') {
                    $lead = $complexLead;
                } elseif ($lead !== $complexLead) {
                    return null;
                }
            }

            $last            = $complex[count($complex) - 1];
            $lastCombination = trim($last->comb);

            if ($lastCombination !== '' && $this->countCombinatorWords(
                $lastCombination,
            ) === 1) {
                if ($trailing === '') {
                    $trailing = $lastCombination;
                } elseif ($trailing !== $lastCombination) {
                    return null;
                }
            }

            $candidate = $base === null
                ? $last->sel
                : $this->tokenizer->unifyCompoundsStrict($base, $last->sel);

            if ($candidate === null) {
                return null;
            }

            $base = $candidate;
        }

        $baseComplex = [
            new SelectorComponent($base ?? '', $trailing, $lead !== '' ? $lead : null),
        ];

        /** @var list<Complex> $prefixes */
        $prefixes = [];

        foreach ($complexes as $complex) {
            if (count($complex) > 1) {
                $prefixes[] = array_slice($complex, 0, -1);
            }
        }

        if ($prefixes === []) {
            return [$baseComplex];
        }

        $lastPrefix   = array_pop($prefixes);
        $lastPrefix[] = $baseComplex[0];

        return $this->tokenizer->weave([...$prefixes, $lastPrefix]);
    }

    /**
     * @param ExtensionStore $store
     * @param string $simple
     * @param ExtensionMap $extensionsMap
     * @param string $context
     * @return list<list<Extender>>|null
     */
    private function extendSimpleSelector(
        array &$store,
        string $simple,
        array $extensionsMap,
        string $context,
    ): ?array {
        $pseudo = $this->tokenizer->parsePseudoToken($simple);

        if ($pseudo !== null && $pseudo['selector'] !== null) {
            $extendedPseudos = $this->extendPseudoSelector(
                $store,
                $simple,
                $pseudo,
                $extensionsMap,
                $context,
            );

            if ($extendedPseudos !== null) {
                $choices = [];

                foreach ($extendedPseudos as $pseudoToken) {
                    $choices[] = $this->withoutPseudoChoices($pseudoToken, $extensionsMap)
                        ?? [$this->extenderForSimple($pseudoToken)];
                }

                return $choices;
            }
        }

        $direct = $this->withoutPseudoChoices($simple, $extensionsMap);

        return $direct === null ? null : [$direct];
    }

    /**
     * @param string $simple
     * @param array<string, array<string, Extension>> $extensionsMap
     * @return list<Extender>|null
     */
    private function withoutPseudoChoices(string $simple, array $extensionsMap): ?array
    {
        $extensionsForSimple = $extensionsMap[$simple] ?? null;

        if ($extensionsForSimple === null) {
            return null;
        }

        $choices = [$this->extenderForSimple($simple)];

        foreach ($extensionsForSimple as $extension) {
            $choices[] = [
                'selector' => $extension['extender'],
                'original' => false,
                'context'  => $extension['context'],
            ];
        }

        return $choices;
    }

    /**
     * @param ExtensionStore $store
     * @param ExtensionMap $extensionsMap
     * @param array{name: string, argument: string, selector: string, isElement: bool} $pseudo
     * @return list<string>|null
     */
    private function extendPseudoSelector(
        array &$store,
        string $token,
        array $pseudo,
        array $extensionsMap,
        string $context,
    ): ?array {
        $inner = $this->tokenizer->parseSelectorList($pseudo['selector']);

        $extendedInner = $this->extendComplexListInStore(
            $store,
            $inner,
            $extensionsMap,
            $context,
        );

        if ($extendedInner === null) {
            return null;
        }

        $name           = $pseudo['name'];
        $normalizedName  = $this->normalizePseudoName($name);

        $hadComplexOriginally = false;

        foreach ($inner as $complex) {
            if (count($complex) > 1) {
                $hadComplexOriginally = true;

                break;
            }
        }

        $complexes = $extendedInner;

        if ($normalizedName === 'not' && ! $hadComplexOriginally) {
            $hasSingle = false;

            foreach ($extendedInner as $complex) {
                if (count($complex) === 1) {
                    $hasSingle = true;

                    break;
                }
            }

            if ($hasSingle) {
                $kept = [];

                foreach ($extendedInner as $complex) {
                    if (count($complex) <= 1) {
                        $kept[] = $complex;
                    }
                }

                $complexes = $kept;
            }
        }

        /** @var list<Complex> $expanded */
        $expanded = [];

        foreach ($complexes as $complex) {
            $innerSimple = $this->singleSimpleOfComplex($complex);

            if ($innerSimple === null) {
                $expanded[] = $complex;

                continue;
            }

            $innerPseudo = $this->tokenizer->parsePseudoToken($innerSimple);

            if ($innerPseudo === null || $innerPseudo['selector'] === null) {
                $expanded[] = $complex;

                continue;
            }

            $innerNormalizedName = $this->normalizePseudoName($innerPseudo['name']);

            $isPlainPseudo = in_array(
                $normalizedName,
                ['has', 'host', 'host-context', 'slotted'],
                true,
            );
            $isNotPseudo   = $normalizedName === 'not' && in_array(
                $innerNormalizedName,
                ['is', 'matches', 'where'],
                true,
            );
            $isGroupPseudo = in_array(
                $normalizedName,
                ['is', 'matches', 'where', 'any', 'current'],
                true,
            ) && $innerNormalizedName === $normalizedName;
            $isNthPseudo   = in_array(
                $normalizedName,
                ['nth-child', 'nth-last-child'],
                true,
            ) && $innerPseudo['name'] === $name && $innerPseudo['argument'] === $pseudo['argument'];

            $matched = $isPlainPseudo || $isNotPseudo || $isGroupPseudo || $isNthPseudo;

            if (! $matched) {
                continue;
            }

            if ($isPlainPseudo) {
                $expanded[] = $complex;

                continue;
            }

            foreach ($this->tokenizer->parseSelectorList(
                $innerPseudo['selector'],
            ) as $innerComplex) {
                $expanded[] = $innerComplex;
            }
        }

        if ($normalizedName === 'not' && count($inner) === 1) {
            $tokens = [];

            foreach ($expanded as $complex) {
                $tokens[] = ':' . $name . '(' . $this->complexKey($complex) . ')';
            }

            return $tokens === [] ? null : $tokens;
        }

        $joined = [];

        foreach ($expanded as $complex) {
            $joined[] = $this->complexKey($complex);
        }

        $replaced = implode(', ', $joined);
        $offset   = ($found = strrpos($token, $pseudo['selector'])) === false ? 0 : $found;

        return [
            substr($token, 0, $offset)
            . $replaced
            . substr($token, $offset + strlen($pseudo['selector'])),
        ];
    }

    /**
     * @param ExtensionStore $store
     * @param list<Complex> $complexes
     * @param callable(Complex): bool $isOriginal
     * @return list<Complex>
     */
    private function trimExtendedComplexes(
        array $store,
        array $complexes,
        callable $isOriginal,
    ): array {
        if (count($complexes) > 100) {
            return $complexes;
        }

        /** @var list<Complex> $result */
        $result       = [];
        $numOriginals = 0;

        $reversed   = array_reverse($complexes);
        $totalCount = count($complexes);

        foreach ($reversed as $reverseIndex => $complex) {
            $i = $totalCount - 1 - $reverseIndex;

            if ($isOriginal($complex)) {
                $duplicateIndex = -1;
                $scanIndex      = 0;

                foreach (array_slice($result, 0, $numOriginals) as $originalCandidate) {
                    if ($this->complexKey($originalCandidate) === $this->complexKey($complex)) {
                        $duplicateIndex = $scanIndex;

                        break;
                    }

                    $scanIndex++;
                }

                if ($duplicateIndex >= 0) {
                    $result = $this->rotateSlice($result, $duplicateIndex + 1);

                    continue;
                }

                $numOriginals++;

                array_unshift($result, $complex);

                continue;
            }

            $maxSpecificity = 0;

            foreach ($complex as $component) {
                $maxSpecificity = max(
                    $maxSpecificity,
                    $this->sourceSpecificityForCompound($store, $component->sel),
                );
            }

            $redundant = false;

            foreach ($result as $candidate) {
                if (
                    $this->structuralSpecificity($candidate) >= $maxSpecificity
                    && $this->tokenizer->complexesAreSuperselector($candidate, $complex)
                ) {
                    $redundant = true;

                    break;
                }
            }

            if (! $redundant) {
                foreach (array_slice($complexes, 0, $i) as $earlierCandidate) {
                    if (
                        $this->structuralSpecificity($earlierCandidate) >= $maxSpecificity
                        && $this->tokenizer->complexesAreSuperselector(
                            $earlierCandidate,
                            $complex,
                        )
                    ) {
                        $redundant = true;

                        break;
                    }
                }
            }

            if (! $redundant) {
                array_unshift($result, $complex);
            }
        }

        return $result;
    }

    /**
     * @param list<Complex> $list
     * @return list<Complex>
     */
    private function rotateSlice(array $list, int $end): array
    {
        $moved = $list[$end - 1];

        return [
            ...array_slice($list, 0, 0),
            $moved,
            ...array_slice($list, 0, $end - 1),
            ...array_slice($list, $end),
        ];
    }

    /**
     * @param Complex $complex
     */
    private function complexKey(array $complex): string
    {
        return $this->tokenizer->complexComponentsToString($complex);
    }

    /**
     * @param Complex $complex
     */
    private function isUselessComplex(array $complex): bool
    {
        if ($this->countCombinatorWords($complex[0]->lead ?? '') > 1) {
            return true;
        }

        foreach ($complex as $component) {
            if ($this->countCombinatorWords($component->comb) > 1) {
                return true;
            }
        }

        return false;
    }

    private function countCombinatorWords(string $combinators): int
    {
        $count = 0;

        foreach (explode(' ', $combinators) as $word) {
            if ($word !== '') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param Complex $complex
     */
    private function structuralSpecificity(array $complex): int
    {
        $specificity = ($complex[0]->lead ?? '') !== '' ? 1 : 0;

        foreach ($complex as $component) {
            foreach ($this->tokenizer->tokenizeCompound($component->sel) as $token) {
                if ($token !== '') {
                    $specificity += $this->simpleStructuralSpecificity($token);
                }
            }
        }

        return $specificity;
    }

    private function simpleStructuralSpecificity(string $token): int
    {
        $first = $token[0];

        if ($first === '#') {
            return 1000000;
        }

        if ($first === '.' || $first === '%' || $first === '[') {
            return 1000;
        }

        if ($first === '*') {
            return 0;
        }

        if ($first === ':') {
            return $this->pseudoStructuralSpecificity($token);
        }

        if (str_ends_with($token, '|*')) {
            return 0;
        }

        return 1;
    }

    private function pseudoStructuralSpecificity(string $token): int
    {
        $parsed = $this->tokenizer->parsePseudoToken($token);

        if ($parsed === null || $parsed['isElement']) {
            return 1;
        }

        if ($parsed['selector'] === null) {
            return 1000;
        }

        $normalizedName = $this->normalizePseudoName($parsed['name']);

        return match ($normalizedName) {
            'where'          => 0,
            'is',
            'not',
            'has',
            'matches'        => $this->maxInnerStructuralSpecificity($parsed['selector']),
            'nth-child',
            'nth-last-child' => 1000 + $this->maxInnerStructuralSpecificity(
                $parsed['selector'],
            ),
            default          => 1000,
        };
    }

    private function maxInnerStructuralSpecificity(string $selectorText): int
    {
        $max = 0;

        foreach ($this->tokenizer->parseSelectorList($selectorText) as $complex) {
            $max = max($max, $this->structuralSpecificity($complex));
        }

        return $max;
    }

    private function normalizePseudoName(string $name): string
    {
        $lowered = strtolower($name);

        if ($lowered !== '' && $lowered[0] === '-') {
            $secondDash = strpos($lowered, '-', 1);

            if ($secondDash !== false && $secondDash > 1) {
                $lowered = substr($lowered, $secondDash + 1);
            }
        }

        return $lowered;
    }

    /**
     * @param ExtensionStore $store
     */
    private function sourceSpecificityForCompound(array $store, string $compound): int
    {
        $specificity = 0;

        foreach ($this->tokenizer->tokenizeCompound($compound) as $token) {
            $specificity = max($specificity, $store['sourceSpecificity'][$token] ?? 0);
        }

        return $specificity;
    }

    /**
     * @param Complex $complex
     * @param string $combinators
     * @return Complex
     */
    private function withAdditionalCombinators(array $complex, string $combinators): array
    {
        if ($complex === [] || $combinators === '') {
            return $complex;
        }

        $out       = $complex;
        $lastIndex = count($out) - 1;
        $last      = $out[$lastIndex];

        $out[$lastIndex] = new SelectorComponent(
            $last->sel,
            $last->comb === '' ? $combinators : $last->comb . ' ' . $combinators,
            $last->lead,
        );

        return $out;
    }

    /**
     * @param Complex $complex
     */
    private function isComplexInvisible(array $complex): bool
    {
        foreach ($this->simpleSelectorsRecursive($complex) as $simple) {
            if ($simple !== '' && $simple[0] === '%') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Complex $complex
     * @return list<string>
     */
    private function simpleSelectorsRecursive(array $complex): array
    {
        $simples = [];

        foreach ($complex as $component) {
            foreach ($this->tokenizer->tokenizeCompound($component->sel) as $simple) {
                $simples[] = $simple;

                $pseudo = $this->tokenizer->parsePseudoToken($simple);

                if ($pseudo !== null && $pseudo['selector'] !== null) {
                    foreach ($this->tokenizer->parseSelectorList(
                        $pseudo['selector'],
                    ) as $innerComplex) {
                        foreach ($this->simpleSelectorsRecursive(
                            $innerComplex,
                        ) as $innerSimple) {
                            $simples[] = $innerSimple;
                        }
                    }
                }
            }
        }

        return $simples;
    }

    /**
     * @param Complex $complex
     */
    private function singleSimpleOfComplex(array $complex): ?string
    {
        if (count($complex) !== 1 || ($complex[0]->lead ?? '') !== '') {
            return null;
        }

        $tokens = $this->tokenizer->tokenizeCompound($complex[0]->sel);

        return count($tokens) === 1 && $tokens[0] !== '' ? $tokens[0] : null;
    }

    /**
     * @return array{selector: Complex, original: bool, context: string}
     */
    private function extenderForSimple(string $simple): array
    {
        return [
            'selector' => [new SelectorComponent($simple, '')],
            'original' => true,
            'context'  => '',
        ];
    }

    /**
     * @param list<string> $tokens
     * @return array{selector: Complex, original: bool, context: string}
     */
    private function extenderForCompound(array $tokens): array
    {
        return [
            'selector' => [new SelectorComponent(implode('', $tokens), '')],
            'original' => true,
            'context'  => '',
        ];
    }

    /**
     * @param array{selector: Complex, original: bool, context: string} $extender
     */
    private function assertExtensionMediaContext(array $extender, string $context): void
    {
        $extensionContext = $extender['context'];

        if ($extensionContext === '' || $extensionContext === $context) {
            return;
        }

        throw new SassErrorException('You may not @extend selectors across media queries.');
    }

    /**
     * Detects the same extender extending the same target from two different media
     * queries. This must run even when the target is skipped by
     * assertExtendTargetExists() (e.g. an optional @extend of an undefined private
     * placeholder), since the conflict is independent of whether the target exists.
     *
     * @param array<string, array<string, string>> $extenderContexts
     * @param ExtensionStore $store
     * @param array{type: 'extend', boxId: int, target: string, context: string, optional: bool, priority: int} $event
     */
    private function assertExtendMediaContextIsConsistent(
        array &$extenderContexts,
        array $store,
        array $event,
    ): void {
        $context = $event['context'];

        if ($context === '') {
            return;
        }

        $target = $event['target'];

        foreach ($store['boxes'][$event['boxId']] ?? [] as $extender) {
            if ($this->isUselessComplex($extender)) {
                continue;
            }

            $key  = $this->complexKey($extender);
            $seen = $extenderContexts[$target][$key] ?? '';

            if ($seen !== '' && $seen !== $context) {
                throw new SassErrorException(
                    'You may not @extend the same selector from within different media queries.',
                );
            }

            $extenderContexts[$target][$key] = $context;
        }
    }

    /**
     * @return array<string, bool>
     */
    private function collectLineBreakMap(string $rawSelector): array
    {
        $map = [];

        foreach ($this->tokenizer->splitAtTopLevel(
            $rawSelector,
            [','],
            handleQuotes: true,
            trim: false,
        ) as $part) {
            if (trim($part) === '') {
                continue;
            }

            $leadingLength = strlen($part) - strlen(ltrim($part));

            $canonical = $this->canonicalBreakKey($part);

            if (! array_key_exists($canonical, $map)) {
                $map[$canonical] = str_contains(substr($part, 0, $leadingLength), "\n");
            }
        }

        return $map;
    }

    /**
     * @param array<int, string> $parts
     * @param array<string, bool> $ownLineBreaks
     * @param array<string, true> $inheritedLineBreaks
     */
    private function joinSelectorListWithLineBreaks(
        array $parts,
        array $ownLineBreaks,
        array $inheritedLineBreaks,
    ): string {
        if ($parts === []) {
            return '';
        }

        $result         = $parts[0];
        $partLineBreaks = ($this->extendsState)()->partLineBreaks;

        foreach (array_slice($parts, 1) as $part) {
            $key = $this->canonicalBreakKey($part);
            $hasLineBreak = $ownLineBreaks[$key] ?? (isset($inheritedLineBreaks[$key]) || ($partLineBreaks[$key] ?? false));

            $result .= ($hasLineBreak ? ",\n" : ', ') . $part;
        }

        return $result;
    }

    private function canonicalBreakKey(string $selectorPart): string
    {
        $trimmed    = $this->tokenizer->normalizeSelectorAttributes(trim($selectorPart));
        $complexes = $this->tokenizer->parseSelectorList($trimmed);

        return $this->tokenizer->complexComponentsToString($complexes[0] ?? []);
    }

    /**
     * @param array<int, string> $selectors
     * @return array<int, string>
     */
    private function renderBoxSelectors(array $selectors): array
    {
        $filtered = [];

        foreach ($selectors as $selector) {
            if (str_contains($selector, '%')) {
                continue;
            }

            $filtered[] = $selector;
        }

        return array_values(array_unique($filtered));
    }

    /**
     * @return array<int, string>
     */
    private function applyExtendsIncrementally(string $part): array
    {
        $allResults = [$part];
        $seen       = [$part => true];

        foreach ($this->orderedExtends() as $extend) {
            $hasMatch = false;

            foreach ($allResults as $selector) {
                if (str_contains($selector, $extend['target'])) {
                    $hasMatch = true;

                    break;
                }
            }

            if (! $hasMatch) {
                continue;
            }

            $next = [];

            foreach ($allResults as $selector) {
                $next[] = $selector;

                foreach ($this->replaceExtendTargetInSelectorPart(
                    $selector,
                    $extend['target'],
                    $extend['source'],
                ) as $variant) {
                    if ($variant !== '' && ! isset($seen[$variant])) {
                        $seen[$variant] = true;
                        $next[]         = $variant;
                    }
                }
            }

            $allResults = $next;
        }

        return $allResults;
    }

    /**
     * Strips placeholder selectors that appear inside selector pseudos such as
     * `:is()`, `:where()`, `:matches()` and `:not()`. Returns null when a
     * placeholder remains outside of them, in which case the rule is not emitted.
     */
    private function stripPseudoPlaceholdersFromPart(string $part): ?string
    {
        $parts = $this->tokenizer->splitAtTopLevel($part, [' ', '>', '+', '~']);

        $kept = [];

        foreach ($parts as $raw) {
            $compound = $this->stripPseudoPlaceholdersFromCompound($raw);

            if ($compound === null) {
                return null;
            }

            if ($compound === '') {
                continue;
            }

            $kept[] = $compound;
        }

        if ($kept === []) {
            return '*';
        }

        return implode(' ', $kept);
    }

    private function stripPseudoPlaceholdersFromCompound(string $compound): ?string
    {
        $tokens = $this->tokenizeSelectorCompound($compound);

        $kept = [];

        foreach ($tokens as $token) {
            if (str_contains($token, '%')) {
                if (! str_starts_with($token, ':')) {
                    return null;
                }

                $stripped = $this->stripPseudoTokenPlaceholders($token);

                if ($stripped === null) {
                    return null;
                }

                if ($stripped !== '') {
                    $kept[] = $stripped;
                }

                continue;
            }

            $kept[] = $token;
        }

        return implode('', $kept);
    }

    private function stripPseudoTokenPlaceholders(string $token): ?string
    {
        $parsed = $this->tokenizer->parsePseudoToken($token);

        if ($parsed === null || $parsed['selector'] === null) {
            return null;
        }

        $list = $this->stripPseudoArgumentList($parsed['selector']);

        if (trim($list) === '') {
            if (strtolower($parsed['name']) === 'not') {
                return '';
            }

            return null;
        }

        $prefix = str_starts_with($token, '::') ? '::' : ':';

        return $prefix . $parsed['name'] . '(' . $list . ')';
    }

    private function stripPseudoArgumentList(string $listText): string
    {
        $parts = $this->splitTopLevelSelectorList($listText);

        $kept = [];

        foreach ($parts as $raw) {
            $cleaned = $this->stripPseudoPlaceholdersFromPart($raw);

            if ($cleaned === null || $cleaned === '*') {
                continue;
            }

            $kept[] = $cleaned;
        }

        return implode(', ', $kept);
    }

    /**
     * @return array<int, array{target: string, source: string, priority: int}>
     */
    private function orderedExtends(): array
    {
        $state = ($this->extendsState)();

        if ($state->orderedExtends !== null) {
            return $state->orderedExtends;
        }

        /** @var array<int, array{target: string, source: string, priority: int}> $extends */
        $extends = [];

        foreach ($state->extendMap as $target => $sources) {
            foreach ($sources as $source) {
                $extends[] = [
                    'target'   => $target,
                    'source'   => $source['source'],
                    'priority' => $source['priority'],
                ];
            }
        }

        usort(
            $extends,
            static fn(array $left, array $right): int => $left['priority'] <=> $right['priority'],
        );

        $state->orderedExtends = $extends;

        return $extends;
    }

    private function collectRootExtends(
        RootNode $node,
        Environment $env,
        bool $evaluateVariables,
    ): void {
        foreach ($node->children as $child) {
            if (
                $evaluateVariables
                && (
                    $child instanceof VariableDeclarationNode
                    || $child instanceof ModuleVarDeclarationNode
                )
            ) {
                $this->variableDeclarationApplier->apply($child, $env);
            } elseif ($child instanceof VariableDeclarationNode) {
                $this->recordRootVariable($child, $env);
            } else {
                $this->collectExtends($child, $env);
            }
        }
    }

    private function recordRootVariable(VariableDeclarationNode $node, Environment $env): void
    {
        $scope = $node->global ? $env->getGlobalScope() : $env->getCurrentScope();

        $scope->setVariableExpression($node->name, $node->value, $node->default, $node->line);
    }

    private function collectRuleExtends(RuleNode $node, Environment $env): void
    {
        $rawSelector = $this->interpolation->interpolateText($node->selector, $env, $node);
        $selector    = $rawSelector;

        $parentSelector = $env->getCurrentScope()->ruleExecutionState()->parentSelector();

        if ($parentSelector !== null) {
            $selector = str_contains($selector, '&')
                ? SelectorHelper::resolveNested($selector, $parentSelector)
                : $this->nestedSelectors->combine($selector, $parentSelector);
        }

        $rawSelector = $this->tokenizer->canonicalizeSelectorEscapes($rawSelector);
        $selector    = $this->tokenizer->canonicalizeSelectorEscapes($selector);

        $currentContext = $env->getCurrentScope()->ruleExecutionState()->extendDirectiveContext();
        $state          = ($this->extendsState)();
        $lineBreaks     = $this->collectLineBreakMap($selector);

        $state->partLineBreaks += $lineBreaks;

        $rawParts = $this->splitTopLevelSelectorList($rawSelector);

        $resolvedParts = [];

        foreach ($this->splitTopLevelSelectorList($selector) as $selectorPart) {
            $selectorPart = $this->tokenizer->normalizeSelectorAttributes($selectorPart);

            $resolvedParts[] = $selectorPart;

            $state->selectorContexts[$selectorPart] ??= [];
            $state->selectorContexts[$selectorPart][$currentContext] = true;

            foreach ($this->splitSelectorCompoundsByDescendant($selectorPart) as $compound) {
                foreach ($this->tokenizeSelectorCompound($compound) as $simpleSelector) {
                    $state->selectorContexts[$simpleSelector] ??= [];
                    $state->selectorContexts[$simpleSelector][$currentContext] = true;
                }
            }
        }

        $state->ruleCount++;

        $state->events[] = [
            'type'          => 'rule',
            'boxId'         => $state->ruleCount - 1,
            'rawParts'      => $rawParts,
            'resolvedParts' => $resolvedParts,
            'lineBreaks'    => $lineBreaks,
            'context'       => $currentContext,
        ];

        $env->enterScope();
        $env->getCurrentScope()->ruleExecutionState()->setParentSelector($selector);

        $state->ruleStack[] = $state->ruleCount - 1;

        try {
            $this->collectChildren(
                $node->children,
                $env,
                $selector,
                $currentContext,
                applyDeclarations: true,
            );
        } finally {
            array_pop($state->ruleStack);

            $env->exitScope();
        }
    }

    private function collectSupportsExtends(SupportsNode $node, Environment $env): void
    {
        $condition      = trim($node->condition);
        $contextSegment = '@supports' . ($condition !== '' ? ' ' . $condition : '');

        $this->collectExtendsInDirectiveContext($node->body, $contextSegment, $env);
    }

    private function collectDirectiveExtends(DirectiveNode $node, Environment $env): void
    {
        if (! $node->hasBlock) {
            return;
        }

        $name   = strtolower(trim($node->name));
        $prelude = trim($node->prelude);

        if ($name === 'media' && (str_contains($prelude, '$') || str_contains(
            $prelude,
            '#{',
        ))) {
            $prelude = $this->text->resolveDirectivePrelude($prelude, $env, $node);
        }

        $contextSegment = $name === 'layer' ? '' : '@' . $name . ($prelude !== '' ? ' ' . $prelude : '');

        /** @var array<int, AstNode> $body */
        $body = $node->body;

        $this->collectExtendsInDirectiveContext($body, $contextSegment, $env);
    }

    private function collectIncludeExtends(IncludeNode $node, Environment $env): void
    {
        $caller = $env->getCurrentScope();
        $module = null;

        if ($node->namespace === null || $node->namespace === '') {
            $definition = $caller->findMixin($node->name)?->definition;
        } else {
            $module     = $caller->getModule($node->namespace);
            $definition = $module?->findModuleMixin($node->name);
        }

        if ($definition === null) {
            return;
        }

        $depth = ($this->callableDepth)();

        try {
            $depth->enter('@include');
        } catch (MaxIterationsExceededException) {
            return;
        }

        try {
            $arguments = $this->callArguments->resolveCallArguments($node->arguments, $env);

            $env->enterScope($definition->closureScope, $definition->importDirectory);

            try {
                $scope = $env->getCurrentScope();
                $scope->setContentBlock(new ContentBlock(
                    $node->hasContent,
                    $node->contentBlock,
                    $node->contentArguments,
                    $caller,
                ), );

                if ($module !== null) {
                    $scope->setModuleGlobalTarget($module);
                }

                $this->collectCallableBody(
                    $definition->body,
                    $definition->arguments,
                    $arguments,
                    $caller,
                    $env,
                    $arguments->separator,
                );
            } finally {
                $env->exitScope();
            }
        } catch (SassThrowable $sassThrowable) {
            if ($sassThrowable instanceof SassErrorException) {
                throw $sassThrowable;
            }

            // Rendering evaluates the call again with the stylesheet's module bindings.
        } finally {
            $depth->leave();
        }
    }

    private function collectContentExtends(ContentNode $node, Environment $env): void
    {
        $caller  = $env->getCurrentScope();
        $content = $caller->contentBlock();

        if ($content === null || ! $content->hasContent) {
            return;
        }

        $arguments = $this->callArguments->resolveCallArguments($node->arguments, $env);

        $env->enterScope($content->closureScope);

        try {
            $target = $caller->moduleGlobalTarget();

            if ($target !== null) {
                $env->getCurrentScope()->setModuleGlobalTarget($target);
            }

            $this->collectCallableBody(
                $content->body,
                $content->arguments,
                $arguments,
                $caller,
                $env,
            );
        } finally {
            $env->exitScope();
        }
    }

    /**
     * @param array<int, AstNode> $body
     * @param array<int, ArgumentNode> $parameters
     */
    private function collectCallableBody(
        array $body,
        array $parameters,
        ResolvedCallArguments $arguments,
        Scope $caller,
        Environment $env,
        string $restSeparator = 'comma',
    ): void {
        $scope = $env->getCurrentScope();
        $scope->markAsCallableBody();

        $callerState = $caller->ruleExecutionState();
        $selector    = $callerState->parentSelector();
        $context     = $callerState->extendDirectiveContext();
        $ruleState   = $scope->ruleExecutionState();

        if ($selector !== null) {
            $ruleState->setParentSelector($selector);
        }

        $ruleState->setExtendDirectiveContext($context);

        $this->parameterBinder->bind(
            $parameters,
            $arguments->positional,
            $arguments->named,
            $scope,
            fn(AstNode $default): SassValue => $this->defaultValues->evaluate($default, $env),
            $restSeparator,
        );

        $this->collectChildren($body, $env, $selector, $context, applyDeclarations: true);
    }

    private function collectIfExtends(
        IfNode $node,
        Environment $env,
        ?string $selector = null,
        string $currentContext = '',
    ): void {
        $branch = $this->resolveIfBranch($node, $env);

        $this->collectChildren(
            $branch,
            $env,
            $selector,
            $currentContext,
            applyDeclarations: true,
        );
    }

    private function collectEachExtends(
        EachNode $node,
        Environment $env,
        ?string $selector = null,
        string $currentContext = '',
    ): void {
        $iterableValue = $this->valueEvaluator->evaluate($node->list, $env);
        $items         = $this->eachLoopBinder->items($iterableValue);

        $env->enterScope();

        try {
            foreach ($items as $item) {
                $this->eachLoopBinder->assign($node->variables, $item, $env);

                $this->collectChildren(
                    $node->body,
                    $env,
                    $selector,
                    $currentContext,
                    applyDeclarations: true,
                );
            }
        } finally {
            $env->exitScope();
        }
    }

    private function collectForExtends(
        ForNode $node,
        Environment $env,
        ?string $selector = null,
        string $currentContext = '',
    ): void {
        $format    = $this->valueSerializer->serialize(...);
        $fromValue = LoopBoundary::requireNumber(
            $this->valueEvaluator->evaluate($node->from, $env),
            $format,
        );
        $toValue   = LoopBoundary::requireNumber(
            $this->valueEvaluator->evaluate($node->to, $env),
            $format,
        );

        $env->enterScope();

        try {
            $this->loopIterator->forLoop(
                (int) $fromValue->value,
                (int) $toValue->value,
                $node->inclusive,
                function (int $i) use ($node, $env, $selector, $currentContext): bool {
                    $env->getCurrentScope()->setVariable($node->variable, new SassNumber($i));

                    $this->collectChildren(
                        $node->body,
                        $env,
                        $selector,
                        $currentContext,
                        applyDeclarations: true,
                    );

                    return true;
                },
            );
        } finally {
            $env->exitScope();
        }
    }

    private function collectWhileExtends(
        WhileNode $node,
        Environment $env,
        ?string $selector = null,
        string $currentContext = '',
    ): void {
        $this->loopIterator->whileLoop(
            fn(): bool => $this->conditionEvaluator->evaluate(
                $node->condition,
                $env,
                origin: $node,
            ),
            function () use ($node, $env, $selector, $currentContext): bool {
                $this->collectChildren(
                    $node->body,
                    $env,
                    $selector,
                    $currentContext,
                    applyDeclarations: true,
                );

                return true;
            },
        );
    }

    /**
     * @param array<int, string> $selectors
     * @param array<int, string> $protectedSelectors
     * @return array<int, string>
     */
    private function trimRedundantSelectors(
        array $selectors,
        array $protectedSelectors = [],
    ): array {
        $protectedLookup = array_flip($protectedSelectors);

        $trimmed = [];
        foreach ($selectors as $index => $selector) {
            if (isset($protectedLookup[$selector])) {
                $trimmed[] = $selector;

                continue;
            }

            $isRedundant = false;

            foreach ($selectors as $otherIndex => $otherSelector) {
                if ($index === $otherIndex || $selector === $otherSelector) {
                    continue;
                }

                if ($this->selectorsAreEquivalent($otherSelector, $selector)) {
                    if ($otherIndex > $index) {
                        $isRedundant = true;

                        break;
                    }

                    continue;
                }

                if ($this->isSuperselectorOf($otherSelector, $selector)) {
                    $isRedundant = true;

                    break;
                }
            }

            if (! $isRedundant) {
                $trimmed[] = $selector;
            }
        }

        return $trimmed;
    }

    private function selectorsAreEquivalent(string $left, string $right): bool
    {
        if (
            $left === ''
            || $right === ''
            || $this->tokenizer->hasUnsupportedTopLevelCombinator($left)
            || $this->tokenizer->hasUnsupportedTopLevelCombinator($right)
        ) {
            return $left === $right;
        }

        $leftCompounds  = $this->splitSelectorCompoundsByDescendant($left);
        $rightCompounds = $this->splitSelectorCompoundsByDescendant($right);

        if (count($leftCompounds) !== count($rightCompounds)) {
            return false;
        }

        foreach ($leftCompounds as $i => $leftCompound) {
            if (
                ! $this->tokenizer->doesCompoundSatisfy($leftCompound, $rightCompounds[$i])
                || ! $this->tokenizer->doesCompoundSatisfy($rightCompounds[$i], $leftCompound)
            ) {
                return false;
            }
        }

        return true;
    }

    private function isSuperselectorOf(string $superselector, string $selector): bool
    {
        if (
            $superselector === ''
            || $selector === ''
            || $superselector === $selector
            || $this->tokenizer->hasUnsupportedTopLevelCombinator($superselector)
            || $this->tokenizer->hasUnsupportedTopLevelCombinator($selector)
        ) {
            return false;
        }

        $superselectorCompounds = $this->splitSelectorCompoundsByDescendant($superselector);
        $selectorCompounds      = $this->splitSelectorCompoundsByDescendant($selector);

        if (count($superselectorCompounds) > count($selectorCompounds)) {
            return false;
        }

        $superselectorPseudo = $this->lastCompoundPseudoElement($superselectorCompounds);
        $selectorPseudo      = $this->lastCompoundPseudoElement($selectorCompounds);

        if ($superselectorPseudo !== $selectorPseudo) {
            return false;
        }

        $index  = 0;
        $length = count($selectorCompounds);

        foreach ($superselectorCompounds as $superselectorCompound) {
            $matched = false;

            while ($index < $length) {
                $selectorCompound = $selectorCompounds[$index];

                if ($this->compoundContainsUniversal($selectorCompound)) {
                    $matched = $this->universalSuperselectorMatch(
                        $selectorCompound,
                        $superselectorCompound,
                    );
                } else {
                    $matched = $this->tokenizer->doesCompoundSatisfy(
                        $selectorCompound,
                        $superselectorCompound,
                    );
                }

                $index++;

                if ($matched) {
                    break;
                }
            }

            if (! $matched) {
                return false;
            }
        }

        return true;
    }

    private function compoundContainsUniversal(string $compound): bool
    {
        foreach ($this->tokenizer->tokenizeCompound($compound) as $token) {
            if ($this->isUniversalTypeToken($token)) {
                return true;
            }
        }

        return false;
    }

    private function isUniversalTypeToken(string $token): bool
    {
        return $token === '*'
            || $token === '*|*'
            || str_ends_with($token, '|*');
    }

    private function universalSuperselectorMatch(
        string $selectorCompound,
        string $superselectorCompound,
    ): bool {
        $selectorTokens      = $this->tokenizer->tokenizeCompound($selectorCompound);
        $superselectorTokens = $this->tokenizer->tokenizeCompound($superselectorCompound);

        $selectorUniversalNamespace = null;

        foreach ($selectorTokens as $token) {
            if ($this->isUniversalTypeToken($token)) {
                $selectorUniversalNamespace = $this->typeTokenNamespace($token);
            }
        }

        foreach ($superselectorTokens as $token) {
            if ($this->isUniversalTypeToken($token)) {
                $namespace = $this->typeTokenNamespace($token);

                if (
                    $namespace !== null
                    && $namespace !== '*'
                    && (
                        $selectorUniversalNamespace === null
                        || $selectorUniversalNamespace !== $namespace
                    )
                ) {
                    return false;
                }

                continue;
            }

            if (! in_array($token, $selectorTokens, true)) {
                return false;
            }
        }

        return true;
    }

    private function typeTokenNamespace(string $token): ?string
    {
        if ($token === '*') {
            return null;
        }

        $parts = explode('|', $token);

        return count($parts) > 1 ? $parts[0] : null;
    }

    /**
     * @param array<int, string> $compounds
     */
    private function lastCompoundPseudoElement(array $compounds): ?string
    {
        $lastCompound = $compounds[count($compounds) - 1];

        foreach ($this->tokenizer->tokenizeCompound($lastCompound) as $token) {
            if ($this->tokenizer->isPseudoElementToken($token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * @param array<int, AstNode> $children
     */
    private function collectExtendsInDirectiveContext(
        array $children,
        string $contextSegment,
        Environment $env,
    ): void {
        $parentContext = $env->getCurrentScope()->ruleExecutionState()->extendDirectiveContext();

        $context = $contextSegment === '' || $parentContext === ''
            ? $parentContext . $contextSegment
            : $parentContext . '|' . $contextSegment;

        $env->enterScope();
        $env->getCurrentScope()->ruleExecutionState()->setExtendDirectiveContext($context);

        try {
            $this->collectChildren($children, $env);
        } finally {
            $env->exitScope();
        }
    }

    /**
     * @param array<int, AstNode> $children
     */
    private function collectChildren(
        array $children,
        Environment $env,
        ?string $selector = null,
        string $currentContext = '',
        bool $applyDeclarations = false,
    ): void {
        foreach ($children as $child) {
            if ($child instanceof ExtendNode && $selector !== null) {
                $extendTargetSelector = $this->interpolation->interpolateText(
                    $child->selector,
                    $env,
                    $child,
                );

                $state = ($this->extendsState)();
                $state->extendSequence++;

                $boxId = $state->ruleStack !== [] ? $state->ruleStack[count(
                    $state->ruleStack,
                ) - 1] : null;

                $sourceParts = [];

                foreach ($this->splitTopLevelSelectorList($selector) as $sourcePart) {
                    if ($sourcePart !== '' && ! $this->tokenizer->hasBogusTrailingCombinator(
                        $sourcePart,
                    )) {
                        $sourceParts[] = $sourcePart;
                    }
                }

                if ($sourceParts === []) {
                    continue;
                }

                foreach ($this->extractSimpleExtendTargetSelectors(
                    $extendTargetSelector,
                ) as $extendTarget) {
                    if ($boxId !== null) {
                        $state->events[] = [
                            'type'     => 'extend',
                            'boxId'    => $boxId,
                            'target'   => $extendTarget,
                            'context'  => $currentContext,
                            'optional' => $child->optional,
                            'priority' => $state->extendSequence,
                        ];
                    }

                    foreach ($sourceParts as $sourcePart) {
                        $state->pendingExtends[] = [
                            'target'   => $extendTarget,
                            'source'   => $sourcePart,
                            'context'  => $currentContext,
                            'optional' => $child->optional,
                            'priority' => $state->extendSequence,
                        ];
                    }
                }

                continue;
            }

            if ($applyDeclarations && $this->variableDeclarationApplier->apply($child, $env)) {
                continue;
            }

            if ($child instanceof IfNode) {
                $this->collectIfExtends($child, $env, $selector, $currentContext);

                continue;
            }

            if ($child instanceof EachNode) {
                $this->collectEachExtends($child, $env, $selector, $currentContext);

                continue;
            }

            if ($child instanceof ForNode) {
                $this->collectForExtends($child, $env, $selector, $currentContext);

                continue;
            }

            if ($child instanceof WhileNode) {
                $this->collectWhileExtends($child, $env, $selector, $currentContext);

                continue;
            }

            $this->collectExtends($child, $env);
        }
    }

    /**
     * @return array<int, AstNode>
     */
    private function resolveIfBranch(IfNode $node, Environment $env): array
    {
        if ($this->conditionEvaluator->evaluate($node->condition, $env, origin: $node)) {
            return $node->body;
        }

        foreach ($node->elseIfBranches as $elseIfBranch) {
            if ($this->conditionEvaluator->evaluate(
                $elseIfBranch->condition,
                $env,
                origin: $elseIfBranch,
            )) {
                return $elseIfBranch->body;
            }
        }

        return $node->elseBody;
    }

    private function assertSimpleExtendTargetSelector(string $target): void
    {
        $target = trim($target);

        if ($this->tokenizer->hasUnsupportedTopLevelCombinator($target)) {
            throw new SassErrorException(
                'Complex selectors may not be extended. Use a simple selector target in @extend.',
            );
        }

        $compounds = $this->splitSelectorCompoundsByDescendant($target);

        if (count($compounds) !== 1) {
            throw new SassErrorException(
                'Complex selectors may not be extended. Use a simple selector target in @extend.',
            );
        }

        $tokens = $this->tokenizeSelectorCompound($compounds[0]);

        if (count($tokens) !== 1) {
            throw new SassErrorException(
                'Compound selectors may not be extended. Use separate @extend directives for each simple selector.',
            );
        }
    }

    /**
     * @return array<int, string>
     */
    private function splitSelectorCompoundsByDescendant(string $selector): array
    {
        return $this->tokenizer->splitAtTopLevel(
            $selector,
            [' '],
            handleQuotes: true,
        );
    }

    /**
     * @return array<int, string>
     */
    private function tokenizeSelectorCompound(string $compound): array
    {
        /** @var array<string, array<int, string>> $cache */
        static $cache = [];

        return $cache[$compound] ??= $this->tokenizer->tokenizeCompound($compound);
    }

    /**
     * @return array<int, string>
     */
    private function replaceExtendTargetInSelectorPart(
        string $part,
        string $target,
        string $extender,
    ): array {
        $structured = $this->replaceExtendTargetInStructuredSelectorPart(
            $part,
            $target,
            $extender,
        );

        if ($structured !== null) {
            return $structured;
        }

        $fallback = $this->replaceExtendTargetInSelectorPartFallback($part, $target, $extender);

        return $fallback === null ? [] : [$fallback];
    }

    /**
     * @return array<int, string>|null
     */
    private function replaceExtendTargetInStructuredSelectorPart(
        string $part,
        string $target,
        string $extender,
    ): ?array {
        $targetTokens = $this->tokenizeSelectorCompound($target);

        if ($targetTokens === []) {
            return null;
        }

        if ($this->tokenizer->hasLeadingTopLevelCombinator($extender)) {
            return null;
        }

        $woven = $this->tokenizer->weaveExtendedSelector($part, $target, $extender);

        return $woven === [] ? null : $woven;
    }

    private function replaceExtendTargetInSelectorPartFallback(
        string $part,
        string $target,
        string $extender,
    ): ?string {
        $partLength   = strlen($part);
        $targetLength = strlen($target);
        $offset       = 0;
        $replacement  = null;

        while (($position = strpos($part, $target, $offset)) !== false) {
            $start      = $position;
            $end        = $start + $targetLength;
            $beforeChar = $start > 0 ? $part[$start - 1] : '';
            $afterChar  = $end < $partLength ? $part[$end] : '';

            if ($this->isValidSelectorTokenBoundary($target, $beforeChar, $afterChar)) {
                $woven = $this->weaveFallbackExtendedSelector(
                    trim(substr($part, 0, $start)),
                    trim(substr($part, $end)),
                    $extender,
                );

                if ($woven !== null) {
                    $replacement = $woven;

                    break;
                }

                $replacement = substr($part, 0, $start) . $extender . substr($part, $end);

                break;
            }

            $offset = $start + 1;
        }

        return $replacement;
    }

    private function weaveFallbackExtendedSelector(
        string $before,
        string $after,
        string $extender,
    ): ?string {
        if ($before === '' || $this->tokenizer->hasUnsupportedTopLevelCombinator($extender)) {
            return null;
        }

        if (! str_contains($before, '>') && ! str_contains($before, '+') && ! str_contains(
            $before,
            '~',
        )) {
            return null;
        }

        $extenderCompounds = $this->splitSelectorCompoundsByDescendant($extender);

        if (count($extenderCompounds) < 2) {
            return null;
        }

        $last     = $extenderCompounds[count($extenderCompounds) - 1];
        $segments = [...array_slice($extenderCompounds, 0, -1), $before, $last];

        if ($after !== '') {
            $segments[] = $after;
        }

        return implode(' ', $segments);
    }

    private function isValidSelectorTokenBoundary(
        string $target,
        string $beforeChar,
        string $afterChar,
    ): bool {
        $firstChar         = $target[0];
        $startsWithSpecial = $firstChar === '.' || $firstChar === '#' || $firstChar === '%';

        $leftBoundary = $beforeChar === ''
            || $startsWithSpecial
            || ! ctype_alnum($beforeChar) && $beforeChar !== '-' && $beforeChar !== '_';

        $rightBoundary = $afterChar === '' || ! ctype_alnum(
            $afterChar,
        ) && $afterChar !== '-' && $afterChar !== '_';

        return $leftBoundary && $rightBoundary;
    }

    private function assertExtendContextIsCompatible(
        string $target,
        string $sourceContext,
    ): void {
        foreach (array_keys(
            ($this->extendsState)()->selectorContexts[$target] ?? [],
        ) as $targetContext) {
            if ($targetContext !== $sourceContext) {
                throw new SassErrorException(
                    'You may not @extend selectors across media queries.',
                );
            }
        }
    }

    private function assertExtendTargetExists(string $target, bool $optional = false): bool
    {
        if (isset(($this->extendsState)()->selectorContexts[$target])) {
            return true;
        }

        if (! str_starts_with($target, '%')) {
            return true;
        }

        if (! NameNormalizer::isPrivate(substr($target, 1))) {
            return true;
        }

        if ($optional) {
            return false;
        }

        throw new SassErrorException('The target selector was not found.');
    }

    private function isPrivatePlaceholderTarget(string $target): bool
    {
        return str_starts_with($target, '%') && NameNormalizer::isPrivate(substr($target, 1));
    }

    /**
     * @return array<int, string>
     */
    private function splitTopLevelSelectorList(string $selector): array
    {
        return $this->tokenizer->splitAtTopLevel(
            $selector,
            [','],
            handleQuotes: true,
        );
    }
}
