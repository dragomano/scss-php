<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;

final readonly class SassColor implements SassValue
{
    public ?float $alpha;

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     */
    public function __construct(
        public string $space,
        public array $channels,
        ?float $alpha = 1.0,
        public ?string $originColorSpace = null,
        public ?array $originSrgbChannels = null,
        public string|SassCssFunction|null $representation = null,
    ) {
        $this->alpha = ColorChannelDecoder::normalizeAlpha($alpha);
    }

    /** @param array{0: ?float, 1: ?float, 2: ?float} $channels */
    public static function fromChannels(
        string $space,
        array $channels,
        ?float $alpha = 1.0,
    ): self {
        $space = ColorChannelSchema::canonicalSpace($space);

        return new self(
            $space,
            ColorChannelDecoder::normalizeConstructorChannels($space, $channels),
            $alpha,
        );
    }

    public function channel(string $channel, ?string $space = null): SassNumber
    {
        [$value, $unit] = ColorChannels::read(
            $this->space,
            $this->channels,
            $this->alpha,
            $channel,
            $space,
            $this->originSrgbChannels,
        );

        return new SassNumber($value, $unit);
    }

    public function same(self $other): bool
    {
        return ColorComparison::same($this, $other);
    }

    public function isMissing(string $channel): bool
    {
        return ColorChannels::isMissing($this, $channel);
    }

    public function isPowerless(string $channel, ?string $space = null): bool
    {
        return ColorChannels::isPowerless($this, $channel, $space);
    }

    public function isInGamut(?string $space = null): bool
    {
        return ColorGamut::contains(
            $this->space,
            $this->channels,
            $space,
            $this->originSrgbChannels,
        );
    }

    public function toGamut(?string $space = null, string $method = 'local-minde'): self
    {
        [$channels, $alpha, $channelsChanged] = (new ColorGamutMapper())->map(
            $this->space,
            $this->channels,
            $this->alpha,
            $space,
            $method,
            $this->originSrgbChannels,
        );

        if (! $channelsChanged && $alpha === $this->alpha) {
            return $this;
        }

        return new self(
            $this->space,
            ColorChannelDecoder::normalizeModifiedChannels(
                ColorChannelSchema::canonicalSpace($this->space),
                $channels,
            ),
            $alpha,
            $channelsChanged ? null : $this->originColorSpace,
            $channelsChanged ? null : $this->originSrgbChannels,
        );
    }

    public function invert(float $weight = 100.0, ?string $space = null): self
    {
        [$channels, $alpha, $changed] = (new ColorInverter())->invert(
            $this->space,
            $this->channels,
            $this->alpha,
            $weight,
            $space,
            $this->originSrgbChannels,
        );

        return $changed
            ? new self(
                $this->space,
                ColorChannelDecoder::normalizeModifiedChannels(
                    ColorChannelSchema::canonicalSpace($this->space),
                    $channels,
                    preserveNonFinite: true,
                ),
                $alpha,
            )
            : $this;
    }

    public function toSpace(string $space): self
    {
        return ColorConversion::toSpace($this, $space);
    }

    public function mix(
        self $other,
        float $weight = 50.0,
        ?string $space = null,
        ?string $hue = null,
    ): self {
        [$resultSpace, $channels, $alpha, $selected] = (new ColorMixer())->mix(
            $this->space,
            $this->channels,
            $this->alpha,
            $other->space,
            $other->channels,
            $other->alpha,
            $weight,
            $space,
            $hue,
            $this->originSrgbChannels,
            $other->originSrgbChannels,
        );

        return match ($selected) {
            true  => $this,
            false => $other,
            null  => new self($resultSpace, $channels, $alpha),
        };
    }

    /** @param array<string, ?float> $channels Native channel units. */
    public function change(array $channels, ?string $space = null): self
    {
        return $this->modify($channels, 'change', $space);
    }

    /** @param array<string, float> $channels Native channel units. */
    public function adjust(array $channels, ?string $space = null): self
    {
        return $this->modify($channels, 'adjust', $space);
    }

    /** @param array<string, float> $channels Percentages between -100 and 100. */
    public function scale(array $channels, ?string $space = null): self
    {
        return $this->modify($channels, 'scale', $space);
    }

    /** @param array<string, ?float> $channels */
    private function modify(array $channels, string $mode, ?string $space): self
    {
        [$result, $alpha] = (new ColorModifier())->modify(
            $this->space,
            $this->channels,
            $this->alpha,
            $channels,
            $mode,
            $space,
            $this->originSrgbChannels,
        );

        $sameChannels = $result === $this->channels;

        return new self(
            $this->space,
            $result,
            $alpha,
            $sameChannels ? $this->originColorSpace : null,
            $sameChannels ? $this->originSrgbChannels : null,
        );
    }
}
