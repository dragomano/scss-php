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
        $previous = $this->ctx->enterCompilation(
            basename($sourceFile ?: $this->options->sourceFile),
        );

        $syntax ??= Syntax::SCSS;
        $output   = '';

        try {
            $this->ctx->session()->outputState->hoistCssImports = true;

            $parsed = $this->runtime->frontend()->parse($source, $syntax);
            $source = $parsed->source;
            $ast    = $parsed->ast;

            $environment = $this->buildEnvironment($ast, str_contains($source, '@extend'));
            $compiled    = $this->compileAst($ast, $environment);
            $output      = $this->postProcess($compiled, $source);
        } finally {
            $this->ctx->leaveCompilation($previous);
        }

        return $output;
    }

    public function compileFile(string $path): string
    {
        $loaded = $this->loader->load($path);

        $sourceFile = $this->options->sourceFile !== 'input.scss'
            ? $this->options->sourceFile
            : $path;

        return $this->compileString(
            $loaded->content,
            SyntaxDetector::detect($path, $loaded->content),
            $sourceFile,
        );
    }

    private function buildEnvironment(RootNode $ast, bool $collectExtends): Environment
    {
        if ($collectExtends) {
            $this->runtime->selector()->collectExtends(
                $ast,
                new Environment(keywordAccess: $this->ctx->session()->keywordAccess),
            );
        }

        $this->runtime->extendsGraph()->finalize($ast);

        return new Environment(keywordAccess: $this->ctx->session()->keywordAccess);
    }

    private function compileAst(StatementNode $ast, Environment $environment): string
    {
        if ($this->options->sourceMapFile !== null) {
            $this->ctx->session()->sourceMapState->startCollection();
        }

        $compiled = $this->runtime->dispatcher()->compile($ast, $environment);

        if ($this->options->sourceMapFile !== null) {
            $this->ctx->session()->sourceMapState->stopCollection();
        }

        return $compiled;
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
            $compiled = implode("\n", $cssImports)
                . ($compiled !== '' ? "\n" . $compiled : '');
        }

        return $this->runtime->render()->optimizeBody(
            StringEscapeDecoder::restoreHashes($compiled),
        );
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
