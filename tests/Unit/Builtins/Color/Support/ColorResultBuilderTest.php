<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassColor;

describe('Native color results and CSS presentation', function () {
    it(
        'keeps original color channels and alpha through output formatting',
        function (string $space, array $channels, ?float $alpha) {
            $color = new SassColor(
                $space,
                $channels,
                $alpha,
            );

            expect((new ValueSerializer())->serialize($color))->not->toBe('')
                ->and($color->space)->toBe($space)
                ->and($color->channels)->toBe($channels)
                ->and($color->alpha)->toBe($alpha);
        },
    )->with([
        ['rgb', [1e-13, 2.1234567890123, 3.0], 0.9999995],
        ['rgb', [255.0, 0.0, 0.0], 0.9999995],
        ['rgb', [300.5, -20.25, 30.75], null],
        ['hsl', [1e-13, 50.0, 40.0], 0.9999995],
        ['hsl', [null, 50.0, 40.0], null],
        ['hwb', [210.0, 20.0, 40.0], 0.9999995],
        ['hwb', [210.0, -20.0, 40.0], 1.0],
        ['hwb', [null, null, 40.0], null],
        ['hwb', [0.0, 20.0, 20.0], 1.0],
        ['lab', [null, 10.0, 20.0], null],
        ['lch', [200.0, 10.0, 20.0], null],
        ['oklab', [2.0, 0.1, 0.2], null],
        ['oklch', [null, null, 20.0], null],
        ['display-p3', [0.1234567890123, null, 1.2], 0.9999995],
    ]);

    it(
        'normalizes changed hue saturation and HWB proportions',
        function (string $space, array $input, array $expected) {
            expect(ColorChannelDecoder::normalizeModifiedChannels($space, $input))->toBe(
                $expected,
            );
        },
    )->with([
        ['hsl', [730.0, -20.0, 40.0], [190.0, 20.0, 40.0]],
        ['hsl', [null, -20.0, 40.0], [null, 20.0, 40.0]],
        ['hwb', [-150.0, 150.0, 50.0], [210.0, 75.0, 25.0]],
        ['hwb', [210.0, 150.0, null], [210.0, 100.0, null]],
        ['lch', [40.0, 10.0, 730.0], [40.0, 10.0, 10.0]],
        ['oklch', [0.4, 0.1, null], [0.4, 0.1, null]],
    ]);

    it('preserves source sRGB precision when only alpha changes', function () {
        $origin = [0.2, 0.4, 0.6];
        $color = new SassColor(
            'hsl',
            [210.0, 50.0, 40.0],
            0.7,
            originSrgbChannels: $origin,
        );
        $result = $color->change(['alpha' => 0.0]);

        expect($result->originSrgbChannels)->toBe($origin)
            ->and($result->channels)->toBe([210.0, 50.0, 40.0])
            ->and($result->alpha)->toBe(0.0);
    });
});
