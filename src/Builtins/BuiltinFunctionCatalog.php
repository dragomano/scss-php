<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Attribute;
use ReflectionClass;

use function ksort;
use function sort;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class BuiltinFunction
{
    /**
     * @param array<string, bool>|null $parameters
     */
    public function __construct(
        public string $name,
        public ?array $parameters = null,
        public ?string $globalName = null,
        public bool $variadic = false,
        public bool $exported = true,
    ) {}
}

final class BuiltinFunctionCatalog
{
    /** @var array<class-string<AbstractModule>, self> */
    private static array $catalogs = [];

    /**
     * @param array<string, array{method: string, function: BuiltinFunction}> $definitions
     * @param list<string> $exportedNames
     * @param list<string> $identityGlobalFunctions
     * @param array<string, string> $mappedGlobalAliases
     */
    private function __construct(
        public readonly array $definitions,
        private readonly array $exportedNames,
        private readonly array $identityGlobalFunctions,
        private readonly array $mappedGlobalAliases,
    ) {}

    /** @param class-string<AbstractModule> $class */
    public static function for(string $class): self
    {
        return self::$catalogs[$class] ??= self::discover($class);
    }

    /** @return list<string> */
    public function exportedNames(): array
    {
        return $this->exportedNames;
    }

    /** @return list<string> */
    public function identityGlobalFunctions(): array
    {
        return $this->identityGlobalFunctions;
    }

    /** @return array<string, string> */
    public function mappedGlobalAliases(): array
    {
        return $this->mappedGlobalAliases;
    }

    /** @param class-string<AbstractModule> $class */
    private static function discover(string $class): self
    {
        $definitions = [];

        foreach ((new ReflectionClass($class))->getMethods() as $method) {
            foreach ($method->getAttributes(BuiltinFunction::class) as $attribute) {
                $function = $attribute->newInstance();

                $definitions[$function->name] = [
                    'method'   => $method->getName(),
                    'function' => $function,
                ];
            }
        }

        $exportedNames           = [];
        $identityGlobalFunctions = [];
        $mappedGlobalAliases     = [];

        foreach ($definitions as $name => $definition) {
            $function = $definition['function'];

            if ($function->exported) {
                $exportedNames[] = $name;
            }

            if ($function->globalName === null) {
                continue;
            }

            if ($function->globalName === $name) {
                $identityGlobalFunctions[] = $name;

                continue;
            }

            $mappedGlobalAliases[$function->globalName] = $name;
        }

        sort($exportedNames);
        sort($identityGlobalFunctions);
        ksort($mappedGlobalAliases);

        return new self(
            $definitions,
            $exportedNames,
            $identityGlobalFunctions,
            $mappedGlobalAliases,
        );
    }
}
