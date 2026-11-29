<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\SassColorModule;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

dataset('color constructor spaces', [
    ['rgb', [10.0, 20.0, 30.0]],
    ['rgba', [10.0, 20.0, 30.0]],
    ['hsl', [210.0, 20.0, 30.0]],
    ['hsla', [210.0, 20.0, 30.0]],
    ['hwb', [210.0, 20.0, 30.0]],
    ['lab', [50.0, 10.0, 20.0]],
    ['lch', [50.0, 10.0, 210.0]],
    ['oklab', [0.5, 0.1, 0.2]],
    ['oklch', [0.5, 0.1, 210.0]],
]);

describe('Native to-space in the color module', function () {
    beforeEach(function () {
        $this->module = new SassColorModule();
    });

    it(
        'keeps generic same-space identity with missing channels and exact origin data',
        function (string $space) {
            $origin = [0.1234567890123, 0.4567890123456, 0.6789012345678];
            $color = new SassColor(
                $space,
                [
                    0.123456789,
                    null,
                    0.3,
                ],
                null,
                originSrgbChannels: $origin,
            );
            $target = $space === 'xyz' ? 'xyz-d65' : $space;

            $result = $this->module->call(
                'to-space',
                [$color, new SassString($target)],
                [],
            );

            expect($result)->toBe($color)
                ->and($color->originSrgbChannels)->toBe($origin)
                ->and($color->channels)->toBe([0.123456789, null, 0.3])
                ->and($color->alpha)->toBeNull()
                ->and((new ValueSerializer())->serialize($color))->toContain('none');
        },
    )->with([
        'srgb',
        'srgb-linear',
        'display-p3',
        'display-p3-linear',
        'a98-rgb',
        'prophoto-rgb',
        'rec2020',
        'xyz-d50',
        'xyz',
    ], );

    it(
        'uses native channels and carries analogous missing fields into generic output',
        function (string $target) {
            $input = new SassColor(
                'srgb',
                [null, 0.4567890123456, 0.6789012345678],
                null,
                representation: new SassCssFunction('color-mix', [
                    new SassString('display-only'),
                ]),
            );

            $result = $this->module->call(
                'to-space',
                [$input, new SassString($target)],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe($target === 'xyz-d65' ? 'xyz' : $target)
                ->and($result->channels[0])->toBeNull()
                ->and($result->alpha)->toBe(0.0)
                ->and((new ValueSerializer())->serialize($result))->toContain('none')
                ->and($input->channels)->toBe([null, 0.4567890123456, 0.6789012345678])
                ->and($input->alpha)->toBeNull();
        },
    )->with([
        'srgb-linear',
        'display-p3',
        'display-p3-linear',
        'a98-rgb',
        'prophoto-rgb',
        'rec2020',
        'xyz-d50',
        'xyz-d65',
    ], );

    it(
        'keeps exact HSL channel state through constructor and conversion',
        function (SassList $input, array $channels, ?float $alpha, string $target) {
            $color = $this->module->call(
                'hsl',
                [$input],
                [],
            );
            $result = $this->module->call(
                'to-space',
                [$color, new SassString($target)],
                [],
            );
            $expected = (new SassColor('hsl', $channels, $alpha))->toSpace($target);

            expect($color)->toBeInstanceOf(SassColor::class)
                ->and($color->channels)->toBe($channels)
                ->and($color->alpha)->toBe($alpha)
                ->and($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe($target)
                ->and($result->channels)->toBe($expected->channels)
                ->and($result->alpha)->toBe($expected->alpha);
        },
    )->with([
        [
            new SassList([
                new SassList([
                    new SassString('none'),
                    new SassNumber(50, '%'),
                    new SassNumber(25, '%'),
                ]),
                new SassNumber(0.7),
            ], 'slash'),
            [null, 50.0, 25.0],
            0.7,
        ],
        [
            new SassList([
                new SassList([
                    new SassNumber(120),
                    new SassNumber(50, '%'),
                    new SassNumber(25, '%'),
                ]),
                new SassString('none'),
            ], 'slash'),
            [120.0, 50.0, 25.0],
            null,
        ],
    ])->with(['lab', 'lch', 'oklab', 'oklch', 'hwb']);

    it(
        'preserves all missing-channel masks and alpha states through constructors and legacy conversions',
        function (
            string $function,
            array $sourceChannels,
            int $mask,
            ?float $alpha,
            string $target,
        ) {
            $space = ColorChannelSchema::spaceForFunction($function);
            $channels = [];
            $components = [];

            foreach ($sourceChannels as $index => $channel) {
                $missing = ($mask & (1 << $index)) !== 0;
                $channels[] = $missing ? null : $channel;
                $unit = $space === 'hwb' && $index > 0 ? '%' : null;
                $components[] = $missing ? new SassString('none') : new SassNumber(
                    $channel,
                    $unit,
                );
            }

            $argument = new SassList([
                new SassList($components),
                $alpha === null ? new SassString('none') : new SassNumber($alpha),
            ], 'slash');
            $snapshot = serialize($argument);
            $expected = (new SassColor($space, $channels, $alpha))->toSpace($target);
            $color = $this->module->call(
                $function,
                [$argument],
                [],
            );
            $result = $this->module->call(
                'to-space',
                [$color, new SassString($target)],
                [],
            );

            expect($color)->toBeInstanceOf(SassColor::class)
                ->and($color->channels)->toBe($channels)
                ->and($color->alpha)->toBe($alpha)
                ->and($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe($target)
                ->and($result->channels)->toBe($expected->channels)
                ->and($result->alpha)->toBe($expected->alpha)
                ->and(serialize($argument))->toBe($snapshot);
        },
    )->with('color constructor spaces')->with(range(0, 7))->with([null, 0.7, 1.0])->with(
        ['rgb', 'hsl', 'hwb'],
    );

    it(
        'converts every generic missing-channel mask to each legacy space',
        function (string $space, int $mask, string $target) {
            $channels = [];
            $components = [new SassString($space)];

            foreach ([0.2, 0.4, 0.6] as $index => $channel) {
                $missing = ($mask & (1 << $index)) !== 0;
                $channels[] = $missing ? null : $channel;
                $components[] = $missing ? new SassString('none') : new SassNumber($channel);
            }

            $argument = new SassList([
                new SassList($components),
                new SassString('none'),
            ], 'slash');
            $expected = (new SassColor($space, $channels, null))->toSpace($target);
            $color = $this->module->call(
                'color',
                [$argument],
                [],
            );
            $result = $this->module->call(
                'to-space',
                [$color, new SassString($target)],
                [],
            );

            expect($color)->toBeInstanceOf(SassColor::class)
                ->and($color->channels)->toBe($channels)
                ->and($color->alpha)->toBeNull()
                ->and($result->space)->toBe($target)
                ->and($result->channels)->toBe($expected->channels)
                ->and($result->alpha)->toBe(0.0);
        },
    )->with(ColorChannelSchema::GENERIC_COLOR_SPACES)->with(range(0, 7))->with(
        ['rgb', 'hsl', 'hwb'],
    );

    it(
        'retains native precision through computed legacy and perceptual color conversions',
        function (
            string $space,
            array $channels,
            int $mask,
            ?float $alpha,
            string $target,
        ) {
            foreach ($channels as $index => $channel) {
                if (($mask & (1 << $index)) !== 0) {
                    $channels[$index] = null;
                }
            }

            $space = ColorChannelSchema::spaceForFunction($space);
            $input = new SassColor(
                $space,
                $channels,
                $alpha,
                representation: new SassCssFunction('color-mix'),
            );
            $expected = (new SassColor($space, $channels, $alpha))->toSpace($target);
            $result = $this->module->call(
                'to-space',
                [$input, new SassString($target)],
                [],
            );

            expect($result)->toBeInstanceOf(SassColor::class)
                ->and($result->space)->toBe($target)
                ->and($result->channels)->toBe($expected->channels)
                ->and($result->alpha)->toBe($expected->alpha)
                ->and($input->channels)->toBe($channels);
        },
    )->with('color constructor spaces')->with(range(0, 7))->with([null, 0.7, 1.0])
        ->with(['rgb', 'hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch']);

    it('retains near-opaque alpha and raw channel precision through output', function () {
        $color = new SassColor(
            'display-p3',
            [0.1234567890123, null, 1.2],
            0.9999995,
        );
        $result = $this->module->call(
            'to-space',
            [$color, new SassString('display-p3')],
            [],
        );
        $css = (new ValueSerializer())->serialize($result);

        expect($css)->toContain('none')
            ->and($result->channels)->toBe([0.1234567890123, null, 1.2])
            ->and($result->alpha)->toBe(0.9999995);
    });
});
