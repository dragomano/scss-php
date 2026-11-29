<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\States\LoadedModule;
use Bugo\SCSS\StylesheetParserInterface;
use Tests\Support\RuntimeFactory;

describe('Module service', function () {
    beforeEach(function () {
        $this->loader = new class implements LoaderInterface {
            public array $files = [];

            public array $paths = [];

            public function addPath(string $path): void
            {
                $this->paths[] = $path;
            }

            public function load(string $url, bool $fromImport = false): LoadedFile
            {
                return $this->files[$url] ?? new LoadedFile($url, '');
            }
        };

        $this->parser = new class implements ExpressionParserInterface, StylesheetParserInterface {
            public function parse(
                string $source,
                ParseOptions $options = new ParseOptions(),
            ): ParsedStylesheet {
                return new ParsedStylesheet(new RootNode([]), $source);
            }

            public function parseInlineExpression(
                string $expr,
                ParseOptions $options = new ParseOptions(),
            ): AstNode {
                return new StringNode($expr);
            }
        };

        $this->runtime = RuntimeFactory::createRuntime(
            loader: $this->loader,
            parser: $this->parser,
        );

        $this->module = $this->runtime->module();
        $this->state  = $this->module->state();
    });

    it('handleUse() returns early for built-in wildcard namespaces', function () {
        $env = new Environment();

        $this->module->handleUse(new UseNode('sass:math', '*'), $env);

        expect($env->getCurrentScope()->hasModuleLocal('*'))->toBeFalse();
    });

    it('handleUse() throws on duplicate local namespaces', function () {
        $env = new Environment();
        $env->getCurrentScope()->addModule('theme', new Scope());

        expect(fn() => $this->module->handleUse(new UseNode('theme', 'theme'), $env))
            ->toThrow(ModuleResolutionException::class);
    });

    it('handleUse() throws when configuring a non-default module variable', function () {
        $env = new Environment();

        $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');

        expect(fn() => $this->module->handleUse(
            new UseNode(
                'theme',
                'theme',
                ['color' => new StringNode('red')],
            ),
            $env,
        ))->toThrow(
            ModuleResolutionException::class,
            "This variable isn't declared with !default in the target stylesheet, so it can't be configured: \$color (in module '/tmp/_theme.scss').",
        );
    });

    it('handleUse() reuses already loaded modules by file id', function () {
        $env    = new Environment();
        $scope  = new Scope();
        $module = new LoadedModule(
            '/tmp/_theme.scss',
            $scope,
            new RawChunk(''),
        );

        $this->state->addByNamespace('/tmp/_theme.scss', $module);
        $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');
        $this->module->handleUse(new UseNode('theme', 'theme'), $env);

        expect($this->state->getByNamespace('theme'))->toBeInstanceOf(LoadedModule::class)
            ->and($env->getCurrentScope()->getModule('theme'))->toBe($scope)
            ->and($env->getGlobalScope()->getModule('theme'))->toBe($scope);
    });

    it('handleUse() reuses forwarded module cache when no configuration is given', function () {
        $env   = new Environment();
        $scope = new Scope();

        $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');
        $this->state->forwardedModules['theme'] = ['scope' => $scope, 'css' => new RawChunk(
            '',
        )];

        $this->module->handleUse(new UseNode('theme', 'theme'), $env);

        expect($this->state->getByNamespace('theme')->scope)->toBe($scope)
            ->and($env->getCurrentScope()->getModule('theme'))->toBe($scope)
            ->and($this->state->emittedUseCss['/tmp/_theme.scss'])->toBeTrue();
    });

    it(
        'handleUse() skips re-emitting wildcard module css that was already emitted',
        function () {
            $env = new Environment();

            $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');
            $this->state->emittedUseCss['/tmp/_theme.scss'] = true;

            expect($this->module->handleUse(new UseNode('theme', '*'), $env)->content())->toBe(
                '',
            )
                ->and($this->state->anonymousUseModules['/tmp/_theme.scss'])->toBeInstanceOf(
                    LoadedModule::class,
                );
        },
    );

    it('handleUse() throws for circular module dependencies', function () {
        $env = new Environment();

        $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');
        $this->state->loadingFiles['/tmp/_theme.scss'] = true;

        expect(fn() => $this->module->handleUse(new UseNode('theme', 'theme'), $env))
            ->toThrow(ModuleResolutionException::class);
    });

    it(
        'loadAndEvaluateModule() throws for circular dependencies during import evaluation',
        function () {
            $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');
            $this->state->loadingFiles['/tmp/_theme.scss'] = true;

            expect(fn() => $this->module->loadAndEvaluateModule('theme', fromImport: true))
                ->toThrow(ModuleResolutionException::class);
        },
    );

    it('moduleCssInBranch() returns empty css for already compiling modules', function () {
        $this->state->branchCompileFiles['/session']['/tmp/_theme.scss'] = true;

        expect(
            $this->module->moduleCssInBranch('/tmp/_theme.scss', '/session')->content(),
        )->toBe(
            '',
        );
    });

    it('loadAndEvaluateModule() returns empty css when compilation is disabled', function () {
        $this->loader->files['theme'] = new LoadedFile('/tmp/_theme.scss', '');

        $result = $this->module->loadAndEvaluateModule('theme', compileCss: false);

        expect($result['css']->content())->toBe('');
    });
});
