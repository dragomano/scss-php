<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ElseIfNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\FunctionDeclarationNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MixinNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Services\GlobalVariableSlotInitializer;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Global variable slots', function () {
    beforeEach(function () {
        $this->scope = new Scope();
    });

    it('leaves empty bodies and expression nodes without variable slots', function () {
        GlobalVariableSlotInitializer::initialize([], $this->scope);
        GlobalVariableSlotInitializer::initialize([new StringNode('$missing')], $this->scope);

        expect($this->scope->getVariables())->toBe([]);
    });

    it(
        'creates only missing global slots without evaluating or changing declarations',
        function (bool $default) {
            $value      = new StringNode('unresolved($missing)');
            $global     = new VariableDeclarationNode(
                'global_name',
                $value,
                global: true,
                default: $default,
                line: 9,
            );
            $local      = new VariableDeclarationNode(
                'local_name',
                $value,
                default: true,
            );
            $configured = new SassNumber(7);

            $this->scope->setConfiguredVariables(
                ['global-name' => new VariableEntry($configured)],
            );

            GlobalVariableSlotInitializer::initialize([$global, $local], $this->scope);

            expect($this->scope->findVariableEntry('global-name')?->value)->toBeInstanceOf(
                SassNull::class,
            )
                ->and($this->scope->hasVariable('local-name'))->toBeFalse()
                ->and($this->scope->getConfiguredVariables())->toEqual(
                    ['global-name' => new VariableEntry($configured)],
                )
                ->and($global->value)->toBe($value)
                ->and($global->line)->toBe(9)
                ->and($local->value)->toBe($value);
        },
    )->with([false, true]);

    it(
        'preserves existing values including false, zero, empty strings and Sass null',
        function (SassValue $value) {
            $this->scope->setVariableLocal('global-name', $value);

            $declaration = new VariableDeclarationNode(
                'global_name',
                new StringNode('$missing'),
                global: true,
            );

            GlobalVariableSlotInitializer::initialize([$declaration], $this->scope);

            expect($this->scope->findVariableEntry('global-name')?->value)->toBe($value);
        },
    )->with([
        'false'        => [fn() => SassBoolean::fromBool(false)],
        'zero'         => [fn() => new SassNumber(0)],
        'empty string' => [fn() => new SassString('')],
        'Sass null'    => [fn() => SassNull::instance()],
    ]);

    it(
        'does not replace inherited values and creates new slots in the supplied scope',
        function () {
            $parent   = new Scope();
            $existing = SassBoolean::fromBool(false);

            $parent->setVariableLocal('existing', $existing);

            $child = new Scope($parent);

            GlobalVariableSlotInitializer::initialize([
                new VariableDeclarationNode(
                    'existing',
                    new NumberNode(1),
                    global: true,
                ),
                new VariableDeclarationNode(
                    'fresh',
                    new NumberNode(2),
                    global: true,
                ),
            ], $child);

            expect($child->findVariableEntry('existing')?->value)->toBe($existing)
                ->and($child->getVariables())->toHaveKeys(['fresh'])->not->toHaveKey('existing')
                ->and($child->findVariableEntry('fresh')?->value)->toBeInstanceOf(
                    SassNull::class,
                )
                ->and($parent->hasVariable('fresh'))->toBeFalse();
        },
    );

    it(
        'normalizes duplicate names and preserves the same slot across repeated scans',
        function () {
            $statements = [
                new VariableDeclarationNode(
                    'line_height',
                    new NumberNode(1),
                    global: true,
                ),
                new VariableDeclarationNode(
                    'line-height',
                    new NumberNode(2),
                    global: true,
                ),
            ];

            GlobalVariableSlotInitializer::initialize($statements, $this->scope);

            $first = $this->scope->findVariableEntry('line-height');

            GlobalVariableSlotInitializer::initialize($statements, $this->scope);

            $other = new Scope();

            GlobalVariableSlotInitializer::initialize($statements, $other);

            expect($this->scope->getVariables())->toHaveCount(1)
                ->and($this->scope->findVariableEntry('line_height'))->toBe($first)
                ->and($other->findVariableEntry('line-height')?->value)->toBeInstanceOf(
                    SassNull::class,
                )
                ->and($other->findVariableEntry('line-height'))->not->toBe($first);
        },
    );

    it('prepares slots inside nested statement bodies without executing them', function () {
        $value = new StringNode('$missing');

        $root = new RootNode([
            new MixinNode('unused', body: [
                new VariableDeclarationNode(
                    'from_mixin',
                    $value,
                    global: true,
                ),
            ]),
            new FunctionDeclarationNode('unused', body: [
                new VariableDeclarationNode(
                    'from_function',
                    $value,
                    global: true,
                ),
            ]),
            new RuleNode('.unused', [
                new ForNode(
                    'i',
                    new NumberNode(0),
                    new NumberNode(1),
                    true,
                    [
                        new VariableDeclarationNode(
                            'from_loop',
                            $value,
                            global: true,
                        ),
                    ],
                ),
                new IncludeNode(
                    null,
                    'unused',
                    contentBlock: [
                        new VariableDeclarationNode(
                            'from_content',
                            $value,
                            global: true,
                        ),
                    ],
                    hasContent: true,
                ),
            ]),
        ]);

        GlobalVariableSlotInitializer::initialize([$root], $this->scope);

        expect(array_keys($this->scope->getVariables()))->toBe(
            ['from-mixin', 'from-function', 'from-loop', 'from-content'],
        );

        foreach ($this->scope->getVariables() as $slot) {
            expect($slot)->toBeInstanceOf(SassNull::class);
        }
    });

    it('preserves body, else and else-if scan order independently of conditions', function () {
        $value = new StringNode('$missing');

        $node = new IfNode(
            '$undefined',
            [
                new VariableDeclarationNode(
                    'body_slot',
                    $value,
                    global: true,
                ),
            ],
            [
                new ElseIfNode('$another', [
                    new VariableDeclarationNode(
                        'branch_slot',
                        $value,
                        global: true,
                    ),
                    new IfNode('false', [
                        new VariableDeclarationNode(
                            'nested_slot',
                            $value,
                            global: true,
                        ),
                    ]),
                ]),
            ],
            [new VariableDeclarationNode(
                'else_slot',
                $value,
                global: true,
            )],
        );

        GlobalVariableSlotInitializer::initialize([$node], $this->scope);

        expect(array_keys($this->scope->getVariables()))->toBe(
            ['body-slot', 'else-slot', 'branch-slot', 'nested-slot'],
        );
    });
});
