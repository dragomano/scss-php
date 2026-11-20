<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Services\ForwardCacheKeyBuilder;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Forward cache keys', function () {
    beforeEach(function () {
        $this->serializer = mock(ValueSerializerInterface::class);
        $this->keys      = new ForwardCacheKeyBuilder($this->serializer, Style::EXPANDED);
    });

    it('returns an unconfigured path verbatim without formatting', function (string $path) {
        $this->serializer->shouldNotReceive('serialize');

        expect($this->keys->build($path, []))->toBe($path);
    })->with(['', '../_theme.scss', 'sass:math']);

    it('formats in input order and produces the same canonical key for reordered entries', function () {
        $size          = new SassNumber(2, 'px');
        $color         = new SassString('red');
        $configuration = ['zeta' => $size, 'alpha' => $color];
        $calls         = [];

        $this->serializer->shouldReceive('serialize')->times(4)->andReturnUsing(
            function (SassValue $node, Style $style) use ($size, $color, &$calls): string {
                expect($style)->toBe(Style::EXPANDED)
                    ->and($node === $size || $node === $color)->toBeTrue();

                $calls[] = $node;

                return $node === $size ? '2px' : 'red';
            },
        );

        $expected = "theme\0" . 'a:2:{s:5:"alpha";s:3:"red";s:4:"zeta";s:3:"2px";}';

        expect($this->keys->build('theme', $configuration))->toBe($expected)
            ->and($this->keys->build('theme', ['alpha' => $color, 'zeta' => $size]))->toBe($expected)
            ->and($calls)->toBe([$size, $color, $color, $size])
            ->and($configuration)->toBe(['zeta' => $size, 'alpha' => $color]);
    });

    it('preserves formatted false, zero, empty and Unicode strings in the serialized key', function (SassValue $node, string $formatted, string $serialized) {
        if ($node instanceof SassNull) {
            $this->serializer->shouldNotReceive('serialize');
        } else {
            $this->serializer->shouldReceive('serialize')->once()->with($node, Style::EXPANDED)->andReturn($formatted);
        }

        expect($this->keys->build('theme', ['value' => $node]))->toBe("theme\0" . $serialized);
    })->with([
        'false'           => [fn() => SassBoolean::fromBool(false), 'false', 'a:1:{s:5:"value";s:5:"false";}'],
        'zero'            => [fn() => new SassNumber(0), '0', 'a:1:{s:5:"value";s:1:"0";}'],
        'empty Sass null' => [fn() => SassNull::instance(), '', 'a:1:{s:5:"value";s:0:"";}'],
        'Unicode'         => [fn() => new SassString('é'), 'é', 'a:1:{s:5:"value";s:2:"é";}'],
    ]);

    it('keeps paths, names and formatted values distinct', function () {
        $value = new SassString('value');

        $this->serializer->shouldReceive('serialize')->times(4)->with($value, Style::EXPANDED)
            ->andReturn('2px', '2px', '2px', '3px');

        $first      = $this->keys->build('/a/_theme.scss', ['gap' => $value]);
        $otherPath  = $this->keys->build('/b/_theme.scss', ['gap' => $value]);
        $otherName  = $this->keys->build('/a/_theme.scss', ['space' => $value]);
        $otherValue = $this->keys->build('/a/_theme.scss', ['gap' => $value]);

        expect($first)->not->toBe($otherPath)->not->toBe($otherName)->not->toBe($otherValue);
    });

    it('passes the configured output style when serializing a value', function () {
        $value    = new SassString('value');
        $compressedKeys = new ForwardCacheKeyBuilder($this->serializer, Style::COMPRESSED);

        $this->serializer->shouldReceive('serialize')->once()->with($value, Style::EXPANDED)->andReturn('2px');
        $this->serializer->shouldReceive('serialize')->once()->with($value, Style::COMPRESSED)->andReturn('3px');

        expect($this->keys->build('theme', ['gap' => $value]))
            ->not->toBe($compressedKeys->build('theme', ['gap' => $value]));
    });

    it('propagates formatting errors and can be used again after failure', function () {
        $value = new SassString('value');
        $error = new RuntimeException('format failed');

        $this->serializer->shouldReceive('serialize')->once()->with($value, Style::EXPANDED)->andThrow($error);
        $this->serializer->shouldReceive('serialize')->once()->with($value, Style::EXPANDED)->andReturn('ready');

        try {
            $this->keys->build('theme', ['gap' => $value]);

            throw new LogicException('Expected a formatting error.');
        } catch (RuntimeException $actual) {
            expect($actual)->toBe($error);
        }

        expect($this->keys->build('theme', ['gap' => $value]))
            ->toBe("theme\0" . 'a:1:{s:3:"gap";s:5:"ready";}');
    });
});
