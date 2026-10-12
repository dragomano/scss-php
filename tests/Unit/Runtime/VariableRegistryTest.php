<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\VariableRegistry;

describe('VariableRegistry', function () {
    beforeEach(function () {
        $this->registry = new VariableRegistry();
    });

    it('stores and retrieves values', function () {
        $value = new StringNode('red');

        $this->registry->set('color', $value, 3);

        expect($this->registry->has('color'))->toBeTrue()
            ->and($this->registry->get('color'))->toBe($value)
            ->and($this->registry->getLine('color'))->toBe(3);
    });

    it('preserves null values as defined entries', function () {
        $null = new NullNode();

        $this->registry->set('empty', $null, 5);

        expect($this->registry->has('empty'))->toBeTrue()
            ->and($this->registry->get('empty'))->toBe($null)
            ->and($this->registry->getLine('empty'))->toBe(5);
    });

    it('throws when getting an unknown value', function () {
        expect(fn() => $this->registry->get('missing'))
            ->toThrow(LogicException::class);
    });

    it('returns all stored values', function () {
        $first  = new StringNode('a');
        $second = new StringNode('b');
        
        $this->registry->set('first', $first, 1);
        $this->registry->set('second', $second, 2);

        expect($this->registry->all())->toBe([
            'first'  => $first,
            'second' => $second,
        ]);
    });
});
