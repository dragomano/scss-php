<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\Builtins\SassListModule;
use Bugo\SCSS\Builtins\SassMathModule;
use Bugo\SCSS\Builtins\SassSelectorModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Pure variadic builtin binding', function () {
    it('rejects a rest name as a keyword without changing ready inputs', function (
        Closure $createCall,
        Closure $createValue,
    ) {
        [$module, $name, $restName, $positional] = $createCall();

        $value    = $createValue();
        $named    = [$restName => $value];
        $snapshot = $positional;

        expect($module)->toBeInstanceOf(ModuleInterface::class);
        /** @var ModuleInterface $module */
        expect(fn() => $module->call($name, $positional, $named, null))
            ->toThrow(
                UnknownParameterException::class,
                'No parameter named $' . $restName . '.',
            );
        expect($positional)->toBe($snapshot);
        expect($named)->toBe([$restName => $value]);
        expect($module->call($name, $positional, [], null))->toBeInstanceOf(SassValue::class);
    })->with([
        [fn(): array => [new SassMathModule(), 'min', 'numbers', [new SassNumber(1)]]],
        [fn(): array => [new SassMathModule(), 'max', 'numbers', [new SassNumber(1)]]],
        [fn(): array => [new SassMathModule(), 'hypot', 'numbers', [new SassNumber(1)]]],
        [fn(): array => [new SassListModule(), 'zip', 'lists', [new SassNumber(1)]]],
        [fn(): array => [
            new SassListModule(),
            'slash',
            'elements',
            [new SassNumber(1), new SassNumber(2)]]],
        [fn(): array => [
            new SassSelectorModule(),
            'append',
            'selectors',
            [new SassString('.a')]]],
        [fn(): array => [
            new SassSelectorModule(),
            'nest',
            'selectors',
            [new SassString('.a')]]],
    ])->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => SassBoolean::fromBool(false)],
        [fn(): SassValue => new SassNumber(0)],
        [fn(): SassValue => new SassString('')],
        [fn(): SassValue => new SassString('#{$not_evaluated}', true)],
    ]);

    it('checks the positional minimum before keyword names', function (Closure $createCall) {
        [$module, $name, $positional, $message] = $createCall();

        $value = SassNull::instance();
        $named = ['extra' => $value];

        expect(fn() => $module->call($name, $positional, $named, null))
            ->toThrow(BuiltinArgumentException::class, $message);
        expect($named)->toBe(['extra' => $value]);
    })->with([
        [fn(): array => [
            new SassMathModule(),
            'min',
            [],
            'At least one argument must be passed.',
        ]],
        [fn(): array => [
            new SassMathModule(),
            'max',
            [],
            'At least one argument must be passed.',
        ]],
        [fn(): array => [
            new SassMathModule(),
            'hypot',
            [],
            'At least one argument must be passed.',
        ]],
        [fn(): array => [
            new SassListModule(),
            'slash',
            [],
            'At least two elements are required.',
        ]],
        [fn(): array => [
            new SassListModule(),
            'slash',
            [SassNull::instance()],
            'At least two elements are required.',
        ]],
        [fn(): array => [
            new SassSelectorModule(),
            'append',
            [],
            '$selectors: At least one selector must be passed.',
        ]],
        [fn(): array => [
            new SassSelectorModule(),
            'nest',
            [],
            '$selectors: At least one selector must be passed.',
        ]],
    ]);

    it('counts supplied false and null as slash elements', function () {
        $first  = SassBoolean::fromBool(false);
        $second = SassNull::instance();
        $result = (new SassListModule())->call(
            'slash',
            [$first, $second],
            [],
        );

        expect($result)->toBeInstanceOf(SassList::class);
        /** @var SassList $result */
        expect($result->items)->toBe([$first, $second]);
        expect($result->separator)->toBe('slash');
    });
});
