<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Syntax;
use Bugo\SCSS\Utils\NameNormalizer;
use Throwable;

use function array_merge;
use function dirname;

final readonly class ConfigurableVariableCollector
{
    public function __construct(
        private LoaderInterface $loader,
        private CompilerFrontend $frontend,
    ) {}

    /** @return array<string, true> */
    public function collect(RootNode $ast): array
    {
        return $this->collectAtDepth($ast, 0);
    }

    /** @return array<string, true> */
    private function collectAtDepth(RootNode $ast, int $depth): array
    {
        if ($depth > 10) {
            return [];
        }

        $defaults = [];

        foreach ($ast->children as $node) {
            if ($node instanceof VariableDeclarationNode && $node->default) {
                $defaults[NameNormalizer::normalize($node->name)] = true;
            }

            if ($node instanceof ForwardNode) {
                foreach ($node->configuration as $name => $entry) {
                    if ($entry['default']) {
                        $defaults[NameNormalizer::normalize($name)] = true;
                    }
                }

                $forwardedDefaults = $this->collectFromFile($node->path, $depth + 1);

                if ($node->prefix !== null && $node->prefix !== '') {
                    $prefixed = [];

                    foreach ($forwardedDefaults as $name => $value) {
                        $prefixed[NameNormalizer::normalize($node->prefix . $name)] = $value;
                    }

                    $forwardedDefaults = $prefixed;
                }

                $defaults = array_merge($defaults, $forwardedDefaults);
            }

            if ($node instanceof ImportNode) {
                foreach ($node->imports as $import) {
                    $resolved = ModuleUrl::classifyImport($import);

                    if ($resolved['type'] !== 'sass') {
                        continue;
                    }

                    /** @var array{type: 'sass', path: string} $resolved */
                    $importedDefaults = $this->collectFromFile(
                        $resolved['path'],
                        $depth + 1,
                        true,
                    );
                    $defaults = array_merge($defaults, $importedDefaults);
                }
            }
        }

        return $defaults;
    }

    /** @return array<string, true> */
    private function collectFromFile(string $path, int $depth, bool $fromImport = false): array
    {
        try {
            $file = $this->loader->load($path, $fromImport);

            $this->loader->addPath(dirname($file->path));

            $syntax    = Syntax::fromPath($file->path, $file->content);
            $moduleAst = $this->frontend->parse($file->content, $syntax)->ast;

            return $this->collectAtDepth($moduleAst, $depth);
        } catch (Throwable) {
            return [];
        }
    }
}
