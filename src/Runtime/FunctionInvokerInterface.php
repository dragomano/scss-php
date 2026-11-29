<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassValue;
use Closure;

interface FunctionInvokerInterface
{
    /** @param Closure(string): void|null $logWarning */
    public function invokeFunctionReference(
        SassFunctionRef $reference,
        ResolvedCallArguments $arguments,
        Environment $env,
        int $line = 0,
        ?Closure $logWarning = null,
    ): SassValue;
}
