<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Builtins\SassMathModule;
use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Sass round binding', function () {
    it(
        'keeps its fixed signature independent of display spelling',
        function (string $displayName) {
            $module    = new SassMathModule();
            $first     = new SassNumber(1.5);
            $second    = new SassNumber(2);
            $arguments = [$first, $second];

            expect(fn() => $module->call(
                'round',
                $arguments,
                [],
                new BuiltinCallContext(builtinDisplayName: $displayName),
            ), )
                ->toThrow(
                    TooManyArgumentsException::class,
                    'Only 1 argument allowed, but 2 were passed.',
                );
            expect($arguments)->toBe([$first, $second]);
            expect($module->call('round', [$first], [])->value)->toBe(2);
        },
    )->with(['round', 'math.round', 'numbers.round']);

    it('reports an invalid Sass operand without deferring to CSS', function () {
        $value = new SassString('#{$not_evaluated}', true);

        expect(fn() => (new SassMathModule())->call('round', [$value], []))
            ->toThrow(InvalidArgumentTypeException::class);
        expect($value->value)->toBe('#{$not_evaluated}');
    });

    it(
        'captures a lexical definition before a builtin with the same name',
        function (string $name) {
            $environment = new Environment();

            $scope = $environment->getCurrentScope();
            $scope->defineFunction(
                $name,
                [new ArgumentNode('first'), new ArgumentNode('second')],
                [],
            );

            $definition = $scope->findFunction($name)?->definition;
            $context    = new BuiltinCallContext($environment, new FunctionRegistry());
            $reference  = (new SassMetaModule())->call(
                'get-function',
                [new SassString($name)],
                [],
                $context,
            );

            expect($reference)->toBeInstanceOf(SassFunctionRef::class);
            /** @var SassFunctionRef $reference */
            expect($reference->lockedDefinition)->toBe($definition);
            expect($reference->capturedScope)->toBe($scope);
            expect($reference->builtinBinding)->toBeNull();

            $scope->defineFunction(
                $name,
                [],
                [],
            );

            expect($reference->lockedDefinition)->toBe($definition);
        },
    )->with(['round', 'abs', 'length']);
});
