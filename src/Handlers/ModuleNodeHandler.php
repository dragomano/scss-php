<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\BuiltinMixinResolver;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Services\ModuleUrl;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\Text;

use function count;
use function str_contains;
use function str_starts_with;
use function strlen;

final readonly class ModuleNodeHandler
{
    public function __construct(
        private Interpolation $interpolation,
        private Module $module,
        private ModuleExportMerger $exports,
        private FunctionRegistry $functionRegistry,
        private Render $render,
        private Selector $selector,
        private DeferredChunkManager $chunks,
        private ImportedCssQualifier $importedCss,
        private Text $text,
    ) {}

    public function handleForward(ForwardNode $node, TraversalContext $ctx): string
    {
        $forwardKey  = $this->module->handleForward($node, $ctx->env);
        $moduleState = $this->module->state();

        if (isset($moduleState->emittedForwardCss[$forwardKey])) {
            return '';
        }

        $moduleState->emittedForwardCss[$forwardKey] = true;

        $css = $moduleState->forwardedModules[$forwardKey]['css'];

        if ($css->content() !== '') {
            $namespace = ModuleUrl::deriveNamespace($node->path);
            $loaded    = $moduleState->getByNamespace($namespace);

            if ($loaded !== null) {
                $moduleState->emittedModuleCss[$loaded->id] = true;
            }
        }

        return $this->emit($this->qualifyCssWithinParentSelector(
            $css,
            $this->selector->getCurrentParentSelector($ctx->env),
        ));
    }

    public function handleImport(ImportNode $node, TraversalContext $ctx): string
    {
        $output          = '';
        $prefix          = $this->render->indentPrefix($ctx->indent);
        $endsWithNewline = false;
        $outputState     = $this->render->outputState();

        foreach ($node->imports as $import) {
            $resolvedImport = ModuleUrl::classifyImport($import);

            if ($resolvedImport['type'] === 'css') {
                /** @var array{type: 'css', raw: string} $resolvedImport */
                $canonicalSyntax = $this->render->usesCanonicalCompressedSyntax();

                $quote = $import[0] ?? '';

                $rawSource = $canonicalSyntax && ($quote === "'" || $quote === '"')
                    ? $import : $resolvedImport['raw'];

                $rawImport = $this->text->normalizeCssImportQuery(
                    $rawSource,
                    $ctx->env,
                    $canonicalSyntax,
                    $node,
                );

                if (str_contains($rawImport, '#{')) {
                    $rawImport = $this->interpolation->interpolateText(
                        $rawImport,
                        $ctx->env,
                        $node,
                    );
                }

                $separator = $canonicalSyntax ? '' : ' ';

                $line = $this->render->preserveCssFragment(
                    '@import' . $separator . $rawImport,
                ) . ';';

                if ($outputState->hoistCssImports && $ctx->indent === 0) {
                    $outputState->cssImports[] = $line;

                    continue;
                }

                if ($output !== '' && ! $endsWithNewline) {
                    $this->render->appendChunk($output, "\n");
                }

                $this->render->appendChunk($output, $prefix . $line);

                $endsWithNewline = false;

                continue;
            }

            /** @var array{type: 'sass', path: string} $resolvedImport */
            $path = $resolvedImport['path'];

            if ($path === '') {
                continue;
            }

            $parentSelector = $this->selector->getCurrentParentSelector($ctx->env);
            $inlined        = null;

            if (
                ($parentSelector !== null
                    && $parentSelector !== '')
                || $this->isInsideMediaContext($ctx->env)
            ) {
                $inlined = $this->module->inlineImportedFile(
                    $path,
                    $ctx->env->getCurrentScope(),
                    fn(array $children): string => $this->chunks->compileBodyChunks(
                        $children,
                        $ctx,
                        $ctx->env->getCurrentScope(),
                    ),
                );
            }

            if ($inlined !== null) {
                if ($inlined->content() === '') {
                    continue;
                }

                if ($output !== '' && ! $endsWithNewline) {
                    $this->render->appendChunk($output, "\n");
                }

                $this->render->appendOutputChunk($output, $inlined);

                $text            = $inlined->content();
                $endsWithNewline = $text[strlen($text) - 1] === "\n";

                continue;
            }

            $data = $this->module->loadAndEvaluateModule(
                $path,
                $ctx->env->getCurrentScope()->getConfiguredVariables(),
                true,
                true,
                $ctx->env->getCurrentScope()->getVariableEntries(),
                $ctx->env->getGlobalScope(),
            );

            if (! ($data['cached'] ?? false)) {
                $this->exports->merge(
                    $data['scope'],
                    $ctx->env->getCurrentScope(),
                    trackImportedVariables: true,
                    rebaseClosures: true,
                );

                foreach ($this->functionRegistry->forwardedFunctionBindings(
                    $data['scope'],
                ) as $name => $binding) {
                    $ctx->env->getCurrentScope()->importBuiltinFunction($name, $binding);
                }

                foreach (BuiltinMixinResolver::exports($data['scope']) as $name => $binding) {
                    $ctx->env->getCurrentScope()->importBuiltinMixin($name, $binding);
                }
            }

            $css = $data['css'];

            if ($css->content() === '') {
                continue;
            }

            $qualified = $this->qualifyCssWithinParentSelector($css, $parentSelector);

            if ($qualified === null) {
                continue;
            }

            if ($output !== '' && ! $endsWithNewline) {
                $this->render->appendChunk($output, "\n");
            }

            $indented = $this->render->indentLines($qualified->content(), $prefix);

            $this->render->appendOutputChunk(
                $output,
                $this->render->transformOutput($qualified, $indented),
            );

            $indentedLength  = strlen($indented);
            $endsWithNewline = $indentedLength > 0 && $indented[$indentedLength - 1] === "\n";
        }

        return $output;
    }

    public function handleUse(UseNode $node, TraversalContext $ctx): string
    {
        $css = $this->module->handleUse($node, $ctx->env);

        if (str_starts_with($node->path, 'sass:')) {
            return '';
        }

        $namespace = $node->namespace ?? ModuleUrl::deriveNamespace($node->path);

        if ($namespace === '*') {
            return $this->emit($css);
        }

        $moduleState = $this->module->state();
        $loaded      = $moduleState->getByNamespace($namespace);

        if ($loaded === null) {
            return '';
        }

        $importRoot = $moduleState->currentImportRoot;

        if (
            $importRoot !== ''
            && isset($this->render->outputState()->extends->moduleScopesImport[$importRoot][$loaded->id])
        ) {
            if (isset($moduleState->branchEmittedCss[$importRoot][$loaded->id])) {
                return '';
            }

            $moduleState->branchEmittedCss[$importRoot][$loaded->id] = true;

            return $this->emit($this->module->moduleCssInBranch($loaded->id, $importRoot));
        }

        if (
            isset($moduleState->emittedUseCss[$loaded->id])
            || isset($moduleState->emittedModuleCss[$loaded->id])
        ) {
            return '';
        }

        $moduleState->emittedUseCss[$loaded->id] = true;
        $moduleState->emittedModuleCss[$loaded->id] = true;

        return $this->emit($this->qualifyCssWithinParentSelector(
            $loaded->css,
            $this->selector->getCurrentParentSelector($ctx->env),
        ));
    }

    private function emit(?OutputChunk $chunk): string
    {
        $output = '';

        if ($chunk !== null) {
            $this->render->appendOutputChunk($output, $chunk);
        }

        return $output;
    }

    private function qualifyCssWithinParentSelector(
        OutputChunk $css,
        ?string $parentSelector,
    ): ?OutputChunk {
        if ($css->content() === '' || $parentSelector === null || $parentSelector === '') {
            return $css;
        }

        $qualifiedCss = $this->importedCss->qualify($css->content(), $parentSelector);
        $stackIndex   = count($this->render->outputState()->deferral->atRootStack) - 1;

        if ($stackIndex < 0) {
            return $this->render->transformOutput($css, $qualifiedCss);
        }

        $this->render->outputState()->deferral->atRootStack[$stackIndex][] = $this->render->transformOutput(
            $css,
            $this->render->trimTrailingNewlines($qualifiedCss),
        );

        return null;
    }

    private function isInsideMediaContext(Environment $env): bool
    {
        foreach ($env->getCurrentScope()->ruleExecutionState()->atRuleStack() ?? [] as $entry) {
            if ($entry->type === 'directive' && $entry->name === 'media') {
                return true;
            }
        }

        return false;
    }
}
