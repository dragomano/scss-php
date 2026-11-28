<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\VariableEntry;

use function array_key_exists;
use function array_keys;
use function str_starts_with;
use function strlen;
use function substr;

final readonly class ForwardConfigurationResolver
{
    public function __construct(
        private AstValueEvaluatorInterface $slashDivision,
        private VariableResolver $variables,
    ) {}

    public function evaluateEntry(AstNode $expression, Environment $env): VariableEntry
    {
        $value = $this->slashDivision->evaluate($expression, $env);

        return new VariableEntry($value, valuePosition: $this->variables->expressionPosition(
            $expression,
            $env,
        ));
    }

    /** @return array<string, VariableEntry> */
    public function resolve(ForwardNode $node, Environment $env): array
    {
        $resolved = $this->evaluateExplicitConfiguration($node, $env);

        if (str_starts_with($node->path, 'sass:')) {
            return $resolved;
        }

        $incoming = $this->collectIncomingConfiguration($env);

        if ($incoming !== []) {
            foreach ($this->stripPrefixFromConfiguration(
                $incoming,
                $node->prefix,
            ) as $name => $value) {
                $resolved[$name] ??= $value;
            }
        }

        return $resolved;
    }

    /**
     * @param array<string, VariableEntry> $resolvedConfiguration
     * @return array<string, VariableEntry>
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

            if ($forwardedName === '' || array_key_exists(
                $forwardedName,
                $resolvedConfiguration,
            )) {
                continue;
            }

            $value = $env->getCurrentScope()->findVariableEntry($name);

            if ($value !== null) {
                $resolvedConfiguration[$forwardedName] = $value;
            }
        }

        return $resolvedConfiguration;
    }

    /**
     * @return array<string, VariableEntry>
     */
    private function evaluateExplicitConfiguration(ForwardNode $node, Environment $env): array
    {
        if ($node->configuration === []) {
            return [];
        }

        $resolved = [];

        foreach ($node->configuration as $name => $entry) {
            if ($entry['default']) {
                $scope   = $env->getCurrentScope();
                $binding = $scope->findVariableEntry($name);
                $value   = $binding === null
                    ? $scope->getConfiguredVariableDefault($name)
                    : ($binding->isNull() ? null : $binding);

                if ($value !== null) {
                    $resolved[$name] = $value;

                    continue;
                }
            }

            $resolved[$name] = $this->evaluateEntry($entry['value'], $env);
        }

        return $resolved;
    }

    /** @return array<string, VariableEntry> */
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
     * @param array<string, VariableEntry> $configuration
     * @return array<string, VariableEntry>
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
