<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use function array_keys;
use function array_slice;
use function in_array;
use function str_starts_with;
use function strtolower;

final readonly class ColorChannelSchema
{
    public const array GENERIC_COLOR_SPACES = [
        'srgb',
        'srgb-linear',
        'display-p3',
        'display-p3-linear',
        'a98-rgb',
        'prophoto-rgb',
        'rec2020',
        'xyz',
        'xyz-d50',
        'xyz-d65',
    ];

    public const array SPACE_CHANNEL_TYPES = [
        'rgb'               => ['byte', 'byte', 'byte'],
        'hsl'               => ['hue', 'percent-sat', 'percent-flex'],
        'hwb'               => ['hue', 'percent-flex', 'percent-flex'],
        'srgb'              => ['unit01', 'unit01', 'unit01'],
        'srgb-linear'       => ['unit01', 'unit01', 'unit01'],
        'display-p3'        => ['unit01', 'unit01', 'unit01'],
        'display-p3-linear' => ['unit01', 'unit01', 'unit01'],
        'a98-rgb'           => ['unit01', 'unit01', 'unit01'],
        'prophoto-rgb'      => ['unit01', 'unit01', 'unit01'],
        'rec2020'           => ['unit01', 'unit01', 'unit01'],
        'xyz'               => ['unit01', 'unit01', 'unit01'],
        'xyz-d50'           => ['unit01', 'unit01', 'unit01'],
        'lab'               => ['percent', 'lab-ab', 'lab-ab'],
        'oklab'             => ['fraction01', 'oklab-ab', 'oklab-ab'],
        'lch'               => ['percent', 'lch-c', 'hue'],
        'oklch'             => ['fraction01', 'oklch-c', 'hue'],
    ];

    private const array FUNCTION_CHANNELS = [
        'rgb'   => ['red' => 0, 'green' => 1, 'blue' => 2, 'alpha' => 3],
        'rgba'  => ['red' => 0, 'green' => 1, 'blue' => 2, 'alpha' => 3],
        'hsl'   => ['hue' => 0, 'saturation' => 1, 'lightness' => 2, 'alpha' => 3],
        'hsla'  => ['hue' => 0, 'saturation' => 1, 'lightness' => 2, 'alpha' => 3],
        'hwb'   => ['hue' => 0, 'whiteness' => 1, 'blackness' => 2, 'alpha' => 3],
        'oklch' => ['lightness' => 0, 'chroma' => 1, 'hue' => 2, 'alpha' => 3],
        'oklab' => ['lightness' => 0, 'a' => 1, 'b' => 2, 'alpha' => 3],
        'lch'   => ['lightness' => 0, 'chroma' => 1, 'hue' => 2, 'alpha' => 3],
        'lab'   => ['lightness' => 0, 'a' => 1, 'b' => 2, 'alpha' => 3],
    ];

    public static function spaceForFunction(string $name, bool $caseSensitive = false): ?string
    {
        $name = $caseSensitive ? $name : strtolower($name);

        return match ($name) {
            'rgb',
            'rgba'  => 'rgb',
            'hsl',
            'hsla'  => 'hsl',
            'hwb',
            'lab',
            'lch',
            'oklab',
            'oklch',
            'color' => $name,
            default => null,
        };
    }

    public static function isLegacySpace(string $space): bool
    {
        return in_array(
            $space,
            ['rgb', 'hsl', 'hwb'],
            true,
        );
    }

    public static function isGenericSpace(string $space): bool
    {
        return in_array($space, self::GENERIC_COLOR_SPACES, true);
    }

    public static function isPerceptualSpace(string $space): bool
    {
        return in_array(
            $space,
            ['lab', 'lch', 'oklab', 'oklch'],
            true,
        );
    }

    public static function canonicalSpace(string $space): string
    {
        $space = strtolower($space);

        return $space === 'xyz-d65' ? 'xyz' : $space;
    }

    /**
     * @param string $functionName
     * @param string $channelName
     * @return 0|1|2|3|null
     */
    public function indexForChannel(string $functionName, string $channelName): ?int
    {
        return self::FUNCTION_CHANNELS[$functionName][$channelName] ?? null;
    }

    /** @return array{string, string, string} */
    public function channelNamesForSpace(string $space): array
    {
        if (isset(self::FUNCTION_CHANNELS[$space])) {
            $names = array_slice(
                array_keys(self::FUNCTION_CHANNELS[$space]),
                0,
                3,
            );

            return [$names[0], $names[1], $names[2]];
        }

        return str_starts_with($space, 'xyz') ? ['x', 'y', 'z'] : ['red', 'green', 'blue'];
    }

    /**
     * @param string $space
     * @param string $channel
     * @return 0|1|2|3|null
     */
    public function indexForSpace(string $space, string $channel): ?int
    {
        if (isset(self::FUNCTION_CHANNELS[$space])) {
            return $this->indexForChannel($space, $channel);
        }

        if ($channel === 'alpha') {
            return 3;
        }

        return str_starts_with($space, 'xyz')
            ? (match ($channel) {
                'x'     => 0,
                'y'     => 1,
                'z'     => 2,
                default => null,
            })
            : match ($channel) {
                'red'   => 0,
                'green' => 1,
                'blue'  => 2,
                default => null,
            };
    }
}
