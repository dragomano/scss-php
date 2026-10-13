<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\ForwardCacheKeyBuilder;

describe('Forward cache keys', function () {
    beforeEach(function () {
        $this->formatter = mock(AstValueFormatterInterface::class);
        $this->keys      = new ForwardCacheKeyBuilder($this->formatter);
        $this->env       = new Environment();
    });

    it('returns an unconfigured path verbatim without formatting', function (string $path) {
        $this->formatter->shouldNotReceive('format');

        expect($this->keys->build($path, [], $this->env))->toBe($path);
    })->with(['', '../_theme.scss', 'sass:math']);

    it('formats in input order and produces the same canonical key for reordered entries', function () {
        $size          = new NumberNode(2, 'px');
        $color         = new StringNode('red');
        $configuration = ['zeta' => $size, 'alpha' => $color];
        $calls         = [];

        $this->formatter->shouldReceive('format')->times(4)->andReturnUsing(
            function (AstNode $node, Environment $env) use ($size, $color, &$calls): string {
                expect($env)->toBe($this->env)
                    ->and($node === $size || $node === $color)->toBeTrue();

                $calls[] = $node;

                return $node === $size ? '2px' : 'red';
            },
        );

        $expected = "theme\0" . 'a:2:{s:5:"alpha";s:3:"red";s:4:"zeta";s:3:"2px";}';

        expect($this->keys->build('theme', $configuration, $this->env))->toBe($expected)
            ->and($this->keys->build('theme', ['alpha' => $color, 'zeta' => $size], $this->env))->toBe($expected)
            ->and($calls)->toBe([$size, $color, $color, $size])
            ->and($configuration)->toBe(['zeta' => $size, 'alpha' => $color]);
    });

    it('preserves formatted false, zero, empty and Unicode strings in the serialized key', function (AstNode $node, string $formatted, string $serialized) {
        $this->formatter->shouldReceive('format')->once()->with($node, $this->env)->andReturn($formatted);

        expect($this->keys->build('theme', ['value' => $node], $this->env))->toBe("theme\0" . $serialized);
    })->with([
        'false'           => [new BooleanNode(false), 'false', 'a:1:{s:5:"value";s:5:"false";}'],
        'zero'            => [new NumberNode(0), '0', 'a:1:{s:5:"value";s:1:"0";}'],
        'empty Sass null' => [new NullNode(), '', 'a:1:{s:5:"value";s:0:"";}'],
        'Unicode'         => [new StringNode('é'), 'é', 'a:1:{s:5:"value";s:2:"é";}'],
    ]);

    it('keeps paths, names and formatted values distinct', function () {
        $value = new StringNode('value');

        $this->formatter->shouldReceive('format')->times(4)->with($value, $this->env)
            ->andReturn('2px', '2px', '2px', '3px');

        $first      = $this->keys->build('/a/_theme.scss', ['gap' => $value], $this->env);
        $otherPath  = $this->keys->build('/b/_theme.scss', ['gap' => $value], $this->env);
        $otherName  = $this->keys->build('/a/_theme.scss', ['space' => $value], $this->env);
        $otherValue = $this->keys->build('/a/_theme.scss', ['gap' => $value], $this->env);

        expect($first)->not->toBe($otherPath)->not->toBe($otherName)->not->toBe($otherValue);
    });

    it('does not retain a key when the same node is formatted in a different environment', function () {
        $value    = new StringNode('value');
        $otherEnv = new Environment();

        $this->formatter->shouldReceive('format')->once()->with($value, $this->env)->andReturn('2px');
        $this->formatter->shouldReceive('format')->once()->with($value, $otherEnv)->andReturn('3px');

        expect($this->keys->build('theme', ['gap' => $value], $this->env))
            ->not->toBe($this->keys->build('theme', ['gap' => $value], $otherEnv));
    });

    it('propagates formatting errors and can be used again after failure', function () {
        $value = new StringNode('value');
        $error = new RuntimeException('format failed');
        
        $this->formatter->shouldReceive('format')->once()->with($value, $this->env)->andThrow($error);
        $this->formatter->shouldReceive('format')->once()->with($value, $this->env)->andReturn('ready');

        try {
            $this->keys->build('theme', ['gap' => $value], $this->env);

            throw new LogicException('Expected a formatting error.');
        } catch (RuntimeException $actual) {
            expect($actual)->toBe($error);
        }

        expect($this->keys->build('theme', ['gap' => $value], $this->env))
            ->toBe("theme\0" . 'a:1:{s:3:"gap";s:5:"ready";}');
    });
});
