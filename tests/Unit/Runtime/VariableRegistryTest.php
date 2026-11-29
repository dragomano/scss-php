<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\VariableRegistry;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;

describe('VariableRegistry', function () {
    beforeEach(function () {
        $this->registry = new VariableRegistry();
    });

    it('stores and retrieves values', function () {
        $value = new SassString('red');

        $this->registry->set(
            'color',
            $value,
            3,
        );

        expect($this->registry->has('color'))->toBeTrue()
            ->and($this->registry->get('color')->value)->toBe($value)
            ->and($this->registry->get('color')->line)->toBe(3)
            ->and($this->registry->find('color'))->toBe($this->registry->get('color'));
    });

    it('preserves null values as defined entries', function () {
        $null = SassNull::instance();

        $this->registry->set(
            'empty',
            $null,
            5,
        );

        expect($this->registry->has('empty'))->toBeTrue()
            ->and($this->registry->get('empty')->value)->toBe($null)
            ->and($this->registry->get('empty')->line)->toBe(5)
            ->and($this->registry->find('missing'))->toBeNull();
    });

    it('throws when getting an unknown value', function () {
        expect(fn() => $this->registry->get('missing'))
            ->toThrow(LogicException::class);
    });

    it('returns the stored entries keyed by name', function () {
        $first  = new SassString('a');
        $second = new SassString('b');

        $this->registry->set(
            'first',
            $first,
            1,
        );
        $this->registry->set(
            'second',
            $second,
            2,
        );

        expect($this->registry->all())->toBe([
            'first'  => $this->registry->get('first'),
            'second' => $this->registry->get('second'),
        ]);
    });

    it('replaces a binding without changing a previously returned entry', function () {
        $first = new SassString('first');
        $second = SassNull::instance();
        $this->registry->set(
            'value',
            $first,
            4,
        );
        $entry = $this->registry->get('value');
        $export = $this->registry->all();

        $this->registry->set(
            'value',
            $second,
            9,
        );

        expect($entry->value)->toBe($first)
            ->and($entry->line)->toBe(4)
            ->and($export['value'])->toBe($entry)
            ->and($this->registry->get('value'))->not->toBe($entry)
            ->and($this->registry->get('value')->value)->toBe($second)
            ->and($this->registry->get('value')->line)->toBe(9);

        unset($export['value']);

        expect($this->registry->has('value'))->toBeTrue();
    });
});
