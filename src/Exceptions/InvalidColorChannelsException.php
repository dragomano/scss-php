<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Values\SassNumber;

final class InvalidColorChannelsException extends SassArgumentException
{
    public static function missingAlpha(): self
    {
        return new self('Expected an alpha value after "/".');
    }

    public static function deprecatedAlpha(string $function): self
    {
        return new self(
            $function . '() is only supported for legacy colors. '
            . 'Please use color.channel() instead.',
        );
    }

    public static function constructorArguments(int $count, int $maximum = 1): self
    {
        $noun = $maximum === 1 ? 'argument' : 'arguments';

        return new self("Only $maximum $noun allowed, but $count were passed.");
    }

    public static function duplicateArgument(string $name): self
    {
        return new self("Argument \$$name was passed both by position and by name.");
    }

    public static function unknownArgument(string $name): self
    {
        return new self("No argument named \$$name.");
    }

    public static function constructorChannels(string $space, int $count): self
    {
        return new self("Expected 3 $space channels, but $count were passed.");
    }

    public static function positionalArguments(): self
    {
        return new self(
            'Only one positional argument is allowed. All other arguments must be passed by name.',
        );
    }

    public static function quotedSpace(): self
    {
        return new self('$space: Expected an unquoted color space name.');
    }

    public static function notScalable(string $channel): self
    {
        return new self("\$$channel: Channel isn't scalable.");
    }

    public static function channelUnit(
        string $channel,
        int|float $value,
        ?string $unit,
        string $allowed,
    ): self {
        $rendered = (new NumberSerializer())->serialize(new SassNumber($value, $unit));

        return new self("\$$channel: Expected $rendered to have $allowed.");
    }

    public static function channelRange(
        string $channel,
        int|float $value,
        ?string $unit,
        float $minimum,
        float $maximum,
    ): self {
        $serializer = new NumberSerializer();
        $rendered   = $serializer->serialize(new SassNumber($value, $unit));
        $lower      = $serializer->serialize(new SassNumber($minimum, $unit));
        $upper      = $serializer->serialize(new SassNumber($maximum, $unit));

        return new self("\$$channel: Expected $rendered to be within $lower and $upper.");
    }

    public static function invertSpaceRequired(): self
    {
        return new self('$space: A color space is required to invert a modern color.');
    }

    public static function mixMethodRequired(): self
    {
        return new self(
            '$method: A color interpolation method is required to mix modern colors.',
        );
    }

    public static function mixMethod(): self
    {
        return new self(
            '$method: Expected an unquoted color space, optionally followed by a hue interpolation method for a polar space.',
        );
    }

    public static function modifiedMissingChannel(string $channel): self
    {
        return new self("\$$channel: Modifying a missing color channel is not supported.");
    }

    public static function slashElementCount(string $argument, int $count): self
    {
        $verb = $count === 1 ? 'was' : 'were';

        return new self(
            "\$$argument: Only 2 slash-separated elements allowed, but $count $verb passed.",
        );
    }

    public static function emptyList(string $argument): self
    {
        return new self("\$$argument: Color component list may not be empty.");
    }

    public static function bracketed(string $argument, string $rendered): self
    {
        return new self("\$$argument: Expected an unbracketed list, was $rendered");
    }

    public static function wrongSeparator(string $argument, string $rendered): self
    {
        return new self(
            "\$$argument: Expected a space- or slash-separated list, was $rendered",
        );
    }

    public static function channelType(
        string $argument,
        string $channel,
        string $rendered,
    ): self {
        return new self(
            "\$$argument: Expected $channel channel to be a number, was $rendered.",
        );
    }

    public static function alphaType(string $argument, string $rendered): self
    {
        return new self("\$$argument: Expected alpha to be a number, was $rendered.");
    }

    public static function channelCount(
        string $space,
        string $argument,
        string $rendered,
        int $count,
    ): self {
        return new self(
            "\$$argument: The $space color space has 3 channels but $rendered has $count.",
        );
    }
}
