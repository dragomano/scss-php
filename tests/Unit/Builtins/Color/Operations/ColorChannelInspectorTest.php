<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassString;

describe('Native color channels in builtins', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
    });

    it('queries native data without using the CSS presentation', function () {
        $input = new SassColor(
            'hsl',
            [210.0, 0.0, 40.0],
            null,
            representation: new SassCssFunction('color-mix', [new SassString('display-only')]),
        );

        expect($this->module->call(
            'channel',
            [$input, new SassString('hue')],
            [],
        )->value, )->toBe(210.0)
            ->and($this->module->call(
                'is-powerless',
                [$input, new SassString('hue')],
                [],
            )->value, )->toBeTrue()
            ->and($this->module->call(
                'is-missing',
                [$input, new SassString('alpha')],
                [],
            )->value, )->toBeTrue()
            ->and($this->module->call('space', [$input], [])->value)->toBe('hsl');
    });

    it('reads alpha consistently through explicit color spaces', function (string $space) {
        $color = new SassColor(
            'rgb',
            [51.0, 102.0, 153.0],
            128 / 255,
        );

        expect($this->module->call(
            'channel',
            [$color, new SassString('alpha'), new SassString($space)],
            [],
        )->value, )
            ->toBeCloseTo(128 / 255)
            ->and(fn() => $this->module->call(
                'channel',
                [
                    $color,
                    new SassString('unknown'),
                    new SassString($space),
                ],
                [],
            ), )
            ->toThrow(UnknownColorChannelException::class);
    })->with([
        'rgb',
        'srgb',
        'hsl',
        'hwb',
        'lab',
        'lch',
        'oklab',
        'oklch',
        'xyz-d65',
        'xyz-d50',
        'display-p3',
    ], );

    it('still reads channels from unquoted color literals', function () {
        expect($this->module->call(
            'channel',
            [new SassString('#33669966'), new SassString('alpha')],
            [],
        )->value)->toBeCloseTo(0.4);
    });

    it(
        'reads absent explicit channels as zero while retaining their missing state',
        function () {
            $color = new SassColor('display-p3', [null, 0.0, 0.0]);

            expect($this->module->call(
                'channel',
                [$color, new SassString('red')],
                [],
            )->value, )->toBe(0.0)
                ->and($this->module->call(
                    'is-missing',
                    [$color, new SassString('red')],
                    [],
                )->value, )->toBeTrue()
                ->and($this->module->call(
                    'channel',
                    [$color, new SassString('alpha')],
                    [],
                )->value, )->toBe(1.0);
        },
    );

    it(
        'distinguishes powerless channels from numeric zero',
        function (SassColor $color, string $channel, ?string $space, bool $expected) {
            $named = $space === null ? [] : ['space' => new SassString($space)];

            expect($this->module->call(
                'is-powerless',
                [$color, new SassString($channel)],
                $named,
            )->value, )->toBe($expected);
        },
    )->with([
        [new SassColor('hsl', [0.0, 50.0, 0.0]), 'saturation', null, false],
        [new SassColor('hwb', [0.0, 60.0, 40.0]), 'hue', null, true],
        [new SassColor('lch', [50.0, 0.0, 30.0]), 'hue', 'lch', true],
        [new SassColor('oklch', [0.5, 0.0, 30.0]), 'hue', 'oklch', true],
        [new SassColor('oklab', [0.5, 0.0, 0.0]), 'a', 'oklab', false],
        [new SassColor('oklab', [0.5, 0.0, 0.0]), 'b', 'oklab', false],
        [new SassColor('rgb', [255.0, 255.0, 255.0]), 'hue', 'hwb', true],
        [new SassColor('rgb', [128.0, 128.0, 128.0]), 'hue', 'oklch', true],
    ]);

    it(
        'returns CSS for valid proprietary alpha filters in a module call',
        function (string $filter) {
            $warnings = [];
            $context = new BuiltinCallContext(
                logWarning: static function (string $warning) use (&$warnings): void {
                    $warnings[] = $warning;
                },
                builtinDisplayName: 'color.alpha',
            );

            $result = $this->module->call('alpha', [new SassString($filter)], [], $context);

            expect($result)->toBeInstanceOf(SassCssFunction::class)
                ->and($result->name)->toBe('alpha')
                ->and($result->arguments)->toEqual([new SassString($filter)])
                ->and($warnings)->toBe([
                    '[color-module-compat] Using color.alpha() for a Microsoft filter is deprecated.'
                    . " Recommendation: alpha($filter)",
                ]);
        },
    )->with(['ab=1', "ab\u{00A0}=1"]);

    it('rejects invalid proprietary alpha filter identifiers', function (SassString $input) {
        expect(fn() => $this->module->call(
            'alpha',
            [$input],
            [],
            new BuiltinCallContext(builtinDisplayName: 'color.alpha'),
        ), )
            ->toThrow(MissingFunctionArgumentsException::class, 'expects color arguments');
    })->with([
        new SassString('ab=1', true),
        new SassString('ab'),
        new SassString('=1'),
        new SassString('1a=2'),
        new SassString('a.b=1'),
        new SassString('éa=1'),
        new SassString('aé=1'),
    ]);

    it('checks gamut using the native channels', function () {
        $inside = new SassColor('rgb', [51.0, 102.0, 153.0]);
        $outside = new SassColor('hwb', [210.0, -20.0, 10.0]);

        expect($this->module->call('is-in-gamut', [$inside], [])->value)->toBeTrue()
            ->and($this->module->call('is-in-gamut', [$outside], [])->value)->toBeFalse();
    });
});
