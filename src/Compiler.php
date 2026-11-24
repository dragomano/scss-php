<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\SyntaxDetector;
use Bugo\SCSS\SourceMap\SourceMapEmitter;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function basename;
use function dirname;
use function file_put_contents;
use function implode;
use function str_contains;

final readonly class Compiler implements CompilerInterface
{
    private CompilerContext $ctx;

    private CompilerRuntime $runtime;

    private SourceMapEmitter $sourceMaps;

    public function __construct(
        private CompilerOptions $options = new CompilerOptions(),
        private LoaderInterface $loader = new Loader(),
        StylesheetParserInterface&ExpressionParserInterface $parser = new Parser(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->ctx = new CompilerContext();

        $this->sourceMaps = new SourceMapEmitter(
            $this->ctx->sourceMapGenerator,
            $this->options->includeSources,
            $this->options->outputFile,
        );

        $this->runtime = CompilerRuntimeFactory::create(
            $this->ctx,
            $this->options,
            $this->loader,
            $parser,
            $this->logger,
        );
    }

    public function compileString(
        string $source,
        ?Syntax $syntax = null,
        string $sourceFile = '',
    ): string {
        return $this->compileSource(
            $source,
            $syntax ?? Syntax::SCSS,
            $sourceFile ?: $this->options->sourceFile,
        );
    }

    public function compileFile(string $path): string
    {
        $loaded = $this->loader->load($path);

        $sourceFile = $this->options->sourceFile !== 'input.scss'
            ? $this->options->sourceFile
            : $loaded->path;

        return $this->compileSource(
            $loaded->content,
            SyntaxDetector::detect($path, $loaded->content),
            $sourceFile,
            dirname($loaded->path),
        );
    }

    private function compileSource(
        string $source,
        Syntax $syntax,
        string $sourceFile,
        ?string $importDirectory = null,
    ): string {
        $previous = $this->ctx->enterCompilation(basename($sourceFile));

        try {
            $this->ctx->session()->outputState->hoistCssImports = true;
            $this->ctx->moduleState()->importDirectory          = $importDirectory;

            $maps = $this->ctx->sourceMapState();

            if ($this->options->sourceMapFile !== null) {
                $maps->startCollection();
            }

            $parsed = $this->runtime->frontend()->parse($source, $syntax, $sourceFile);
            $source = $parsed->source;
            $ast    = $parsed->ast;

            $originalSource = $parsed->originalSource ?? $source;
            if ($this->options->sourceMapFile !== null) {
                $maps->registerSource($sourceFile, $originalSource, $ast);
            }

            $environment = $this->buildEnvironment($ast, str_contains($source, '@extend'), $importDirectory);
            $compiled    = $this->compileAst($ast, $environment);

            $maps->stopCollection();

            return $this->postProcess($compiled, $originalSource);
        } finally {
            $this->ctx->leaveCompilation($previous);
        }
    }

    private function buildEnvironment(RootNode $ast, bool $collectExtends, ?string $importDirectory): Environment
    {
        if ($collectExtends) {
            $this->runtime->selector()->collectExtends(
                $ast,
                new Environment(keywordAccess: $this->ctx->session()->keywordAccess),
            );
        }

        $this->runtime->extendsGraph()->finalize($ast, $importDirectory);

        return new Environment(keywordAccess: $this->ctx->session()->keywordAccess);
    }

    private function compileAst(StatementNode $ast, Environment $environment): string
    {
        return $this->runtime->dispatcher()->compile($ast, $environment);
    }

    private function postProcess(string $compiled, string $source): string
    {
        $body = $this->options->sourceMapFile !== null
            && $this->options->style === Style::COMPRESSED
                ? $this->optimizeWithRemappedSourceMap($compiled)
                : $this->optimizeCompiled($compiled);

        $render    = $this->runtime->render();
        $transform = $this->options->outputRules->transformCss;

        if ($transform !== null) {
            $transformed = $transform($body);

            $render->remapMappingsAfterOptimization($body, $transformed);

            $body = $transformed;
        }

        $optimized = $render->prependCharset($body);

        if ($this->options->sourceMapFile !== null) {
            $sourceMap = $this->sourceMaps->emit(
                $optimized,
                $source,
                $this->ctx->sourceMapState()->mappings,
                $this->ctx->currentSourceFile(),
                $this->ctx->sourceMapState()->sources(),
                $this->ctx->sourceMapState()->contents(),
            );

            file_put_contents($this->options->sourceMapFile, $sourceMap);

            return $optimized
                . "\n/*# sourceMappingURL="
                . $this->options->sourceMapFile
                . ' */';
        }

        return $optimized;
    }

    private function optimizeCompiled(string $compiled): string
    {
        $cssImports = $this->ctx->session()->outputState->cssImports;

        if ($cssImports !== []) {
            $prefix   = implode("\n", $cssImports) . ($compiled !== '' ? "\n" : '');
            $compiled = $prefix . $compiled;

            $this->runtime->render()->shiftMappingsByPrefix($prefix);
        }

        $render = $this->runtime->render();
        $body   = $render->optimizeBody(StringEscapeDecoder::restoreHashes($compiled));

        $render->remapMappingsAfterOptimization($compiled, $body);

        return $body;
    }

    private function optimizeWithRemappedSourceMap(string $compiled): string
    {
        $render = $this->runtime->render();
        $body   = $render->optimizeBody(StringEscapeDecoder::restoreHashes($compiled));

        $render->remapMappingsAfterOptimization($compiled, $body);

        $prefix = $this->buildImportPrefix($this->ctx->session()->outputState->cssImports);

        if ($prefix !== '') {
            $render->shiftMappingsByPrefix($prefix);
        }

        return $prefix . $body;
    }

    /**
     * @param array<int, string> $cssImports
     */
    private function buildImportPrefix(array $cssImports): string
    {
        if ($cssImports === []) {
            return '';
        }

        return $this->runtime->render()->optimizeBody(implode("\n", $cssImports));
    }
}
