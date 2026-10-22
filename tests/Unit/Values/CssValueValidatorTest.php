<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Values\CssValueValidator;

describe('CssValueValidator', function () {
    it('rejects empty unbracketed lists and maps at the CSS argument boundary', function () {
        foreach ([new MapNode(isEmptyList: true), new ListNode([], 'space')] as $input) {
            expect(fn() => CssValueValidator::validateArguments([$input]))
                ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.");
        }

        expect(fn() => CssValueValidator::validateArguments([new MapNode()]))
            ->toThrow(SassArgumentException::class, 'Maps are not valid CSS values.');
    });

    it('rejects executable values at the CSS argument boundary', function () {
        $reference = new FunctionReference('rgb');

        foreach ([$reference, new MixinReference('x'), new ModuleReference(builtinName: 'meta'), new FunctionInvocation($reference, [])] as $input) {
            expect(fn() => CssValueValidator::validateArguments([$input]))
                ->toThrow(SassArgumentException::class, 'Callable and module values are not valid CSS values.');
        }
    });

    it('allows null bracketed empty lists and ordinary operands in CSS arguments', function () {
        $input = [new NullNode(), new ListNode([], 'space', true), new NumberNode(1), new StringNode('none')];

        $snapshot = serialize($input);

        CssValueValidator::validateArguments($input);

        expect(serialize($input))->toBe($snapshot);
    });

    it('allows omitted empty-list aliases within CSS lists without allowing standalone empty operands', function () {
        $empty    = new MapNode(isEmptyList: true);
        $input    = new ListNode([new StringNode('var(--x)'), new ListNode([$empty, new NullNode()])]);
        $snapshot = serialize($input);

        CssValueValidator::validateArguments([$input]);

        expect(serialize($input))->toBe($snapshot);
        expect(fn() => CssValueValidator::validateArguments([$empty]))
            ->toThrow(\Bugo\SCSS\Exceptions\InvalidCssValueException::class, "() isn't a valid CSS value.");
        expect(fn() => CssValueValidator::validateArguments([new ListNode([new MapNode()])]))
            ->toThrow(\Bugo\SCSS\Exceptions\InvalidCssValueException::class, 'Maps are not valid CSS values.');
    });

    it('validates named operands and argument-list items without changing their identities', function () {
        $number    = new NumberNode(1);
        $arguments = new ArgumentListNode([$number, new MapNode(isEmptyList: true)]);
        $named     = new NamedArgumentNode('value', $arguments);
        $snapshot  = serialize($named);

        CssValueValidator::validateArguments([$named]);

        expect(serialize($named))->toBe($snapshot)
            ->and($arguments->items[0])->toBe($number)
            ->and(fn() => CssValueValidator::validateArguments([new NamedArgumentNode('value', new MapNode(isEmptyList: true))]))
            ->toThrow(SassArgumentException::class)
            ->and(fn() => CssValueValidator::validateArguments([new ArgumentListNode([new MapNode()])]))
            ->toThrow(SassArgumentException::class);
    });

    it('rejects standalone empty argument lists and invalid nested function operands', function () {
        expect(fn() => CssValueValidator::validateArguments([new ArgumentListNode()]))
            ->toThrow(SassArgumentException::class, "() isn't a valid CSS value.")
            ->and(fn() => CssValueValidator::validateArguments([new FunctionNode('inner', [new MapNode()])]))
            ->toThrow(SassArgumentException::class, 'Maps are not valid CSS values.');
    });
});
