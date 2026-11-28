<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMetaModule;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Numeric keyword transport', function () {
    it(
        'reports a numeric string as an unknown name instead of a PHP type error',
        function (string $name) {
            expect(fn() => (new CallableParameterBinder())->bind(
                [],
                [],
                [$name => SassNull::instance()],
                new Scope(),
                static function (): never {
                    throw new LogicException('Unexpected default evaluation.');
                },
            ))->toThrow(UnknownParameterException::class, 'No parameter named $' . $name . '.');
        },
    )->with([
        'zero'         => ['0'],
        'positive'     => ['1'],
        'negative'     => ['-1'],
        'leading zero' => ['01'],
        'decimal'      => ['1.0'],
        'empty'        => [''],
        'large'        => ['9223372036854775808'],
    ]);

    it(
        'preserves keyword order and value identity through rest and meta keywords',
        function () {
            $scope    = new Scope();
            $values   = [0 => SassNull::instance(), 1 => SassBoolean::fromBool(
                false,
            ), -1 => new SassNumber(
                0,
            ), '01' => new SassString(
                '',
            )];
            $resolved = new ResolvedCallArguments(
                [],
                $values,
                'space',
            );

            (new CallableParameterBinder())->bind(
                [new ArgumentNode('rest', rest: true)],
                $resolved->positional,
                $resolved->named,
                $scope,
                static function (): never {
                    throw new LogicException('Unexpected default evaluation.');
                },
                $resolved->separator,
            );

            $rest = $scope->findVariableEntry('rest')?->value;
            expect($rest)->toBeInstanceOf(SassArgumentList::class);
            /** @var SassArgumentList $rest */
            expect($rest->keywords)->toBe($values)->and($rest->separator)->toBe('space');

            $map = (new SassMetaModule())->call(
                'keywords',
                [$rest],
                [],
            );
            expect($map)->toBeInstanceOf(SassMap::class);
            /** @var SassMap $map */
            expect($map->pairs)->toHaveCount(4);

            foreach ($map->pairs as $index => $pair) {
                expect($pair['key'])->toBeInstanceOf(SassString::class);

                /** @var SassString $key */
                $key  = $pair['key'];
                $name = ['0', '1', '-1', '01'][$index];

                expect($key->value)->toBe($name)->and($key->quoted)->toBeFalse()
                    ->and($pair['value'])->toBe($values[$name]);
            }

            expect(array_keys($rest->keywords))->toBe([0, 1, -1, '01']);
        },
    );

    it('resolves and forwards numeric names without replacing the keyword value', function () {
        $runtime  = RuntimeFactory::createRuntime();
        $callArguments = RuntimeFactory::createCallArgumentResolver($runtime);
        $ctx      = RuntimeFactory::context();
        $value    = SassBoolean::fromBool(false);
        $syntax   = new BooleanNode(false);
        $resolved = $callArguments->resolveCallArguments([
            new SpreadArgumentNode(new MapNode([
                new MapPair(new StringNode('1', true), $syntax),
            ])),
        ], $ctx->env);

        expect(array_keys($resolved->named))->toBe([1])->and($resolved->named[1])->toBe($value);

        $scope = $ctx->env->getCurrentScope();

        (new CallableParameterBinder())->bind(
            [new ArgumentNode('rest', rest: true)],
            $resolved->positional,
            $resolved->named,
            $scope,
            static function (): never {
                throw new LogicException('Unexpected default evaluation.');
            },
        );

        $rest = $scope->findVariableEntry('rest')?->value;

        expect($rest)->toBeInstanceOf(SassArgumentList::class);

        $expanded = $callArguments->resolveCallArguments(
            [new SpreadArgumentNode(new VariableReferenceNode('rest'))],
            $ctx->env,
            explicitKeywordsWin: true,
        );

        expect($expanded->positional)->toBe([])
            ->and(array_keys($expanded->named))->toBe([1])
            ->and($expanded->named[1])->toBe($value);
    });
});
