<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvokerInterface;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassNumber;

describe('Function invocation context', function () {
    it(
        'preserves the execution port and source context when a builtin display name changes',
        function () {
            $environment = new Environment();
            $registry    = new FunctionRegistry();
            $reference   = new SassFunctionRef('saved');
            $value       = new SassNumber(7);
            $arguments   = new ResolvedCallArguments(
                [$value],
                [],
                'space',
            );

            $invoker = mock(FunctionInvokerInterface::class);
            $invoker->shouldReceive('invokeFunctionReference')->once()->with(
                $reference,
                $arguments,
                $environment,
                17,
            )->andReturn($value);

            $warning = static function (string $message): void {};
            $context = new BuiltinCallContext(
                $environment,
                $registry,
                $warning,
                'outer',
                [
                    $value,
                ],
                17,
                $invoker,
            );
            $copy    = $context->withBuiltinDisplayName('meta.call');

            expect($copy)->not->toBe($context)
                ->and($copy->functionInvoker)->toBe($invoker)
                ->and($copy->environment)->toBe($environment)
                ->and($copy->registry)->toBe($registry)
                ->and($copy->logWarning)->toBe($warning)
                ->and($copy->rawArguments)->toBe([$value])
                ->and($copy->callLine)->toBe(17)
                ->and($copy->builtinDisplayName)->toBe('meta.call')
                ->and($context->builtinDisplayName)->toBe('outer')
                ->and($copy->functionInvoker->invokeFunctionReference(
                    $reference,
                    $arguments,
                    $environment,
                    17,
                ), )->toBe($value);
        },
    );
});
