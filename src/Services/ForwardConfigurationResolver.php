<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Runtime\Environment;

use function array_key_exists;
use function array_keys;
use function str_starts_with;
use function strlen;
use function substr;

final readonly class ForwardConfigurationResolver
{
    public function __construct(private AstValueEvaluatorInterface $slashDivision) {}

    /** @return array<string, AstNode> */
    public function resolve(ForwardNode $node, Environment $env): array
    {
        $resolved = $this->evaluateExplicitConfiguration($node, $env);
        $incoming = $this->collectIncomingConfiguration($env);

        if ($incoming !== []) {
            foreach ($this->stripPrefixFromConfiguration($incoming, $node->prefix) as $name => $value) {
                $resolved[$name] ??= $value;
            }
        }

        return $resolved;
    }

    /**
     * @param array<string, AstNode> $resolvedConfiguration
     * @return array<string, AstNode>
     */
    public function applyImportVariables(
        ForwardNode $node,
        Environment $env,
        array $resolvedConfiguration,
    ): array {
        $prefix = $node->prefix ?? '';

        if ($prefix === '') {
            return $resolvedConfiguration;
        }

        foreach (array_keys($env->getCurrentScope()->getVariables()) as $name) {
            if (! str_starts_with($name, $prefix)) {
                continue;
            }

            $forwardedName = substr($name, strlen($prefix));

            if ($forwardedName === '' || array_key_exists($forwardedName, $resolvedConfiguration)) {
                continue;
            }

            $value = $env->getCurrentScope()->getAstVariable($name);

            if ($value !== null) {
                $resolvedConfiguration[$forwardedName] = $value;
            }
        }

        return $resolvedConfiguration;
    }

    /**
     * @return array<string, AstNode>
     */
    private function evaluateExplicitConfiguration(ForwardNode $node, Environment $env): array
    {
        if ($node->configuration === []) {
            return [];
        }

        $resolved = [];

        foreach ($node->configuration as $name => $entry) {
            $valueNode    = $entry['value'];
            $isDefault    = $entry['default'];
            $currentValue = $isDefault
                ? ($env->getCurrentScope()->getAstVariable($name)
                    ?? $env->getCurrentScope()->getConfiguredVariable($name))
                : null;

            if ($currentValue !== null && ! $currentValue instanceof NullNode) {
                $resolved[$name] = $currentValue;

                continue;
            }

            $resolved[$name] = $this->slashDivision->evaluate($valueNode, $env);
        }

        return $resolved;
    }

    /** @return array<string, AstNode> */
    private function collectIncomingConfiguration(Environment $env): array
    {
        $scope = $env->getCurrentScope();

        while ($scope !== null) {
            $config = $scope->getIncomingConfiguration();

            if ($config !== []) {
                return $config;
            }

            $scope = $scope->getParent();
        }

        return [];
    }

    /**
     * @param array<string, AstNode> $configuration
     * @return array<string, AstNode>
     */
    private function stripPrefixFromConfiguration(array $configuration, ?string $prefix): array
    {
        if ($prefix === null || $prefix === '') {
            return $configuration;
        }

        $stripped = [];

        foreach ($configuration as $name => $value) {
            if (str_starts_with($name, $prefix)) {
                $stripped[substr($name, strlen($prefix))] = $value;
            } else {
                $stripped[$name] = $value;
            }
        }

        return $stripped;
    }
}
