<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\ModuleVariableAssignerInterface;
use Bugo\SCSS\Services\VariableAssignment;
use Bugo\SCSS\Services\VariableDeclarationApplier;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Tests\Support\RuntimeFactory;

describe('VariableDeclarationApplier', function () {
    beforeEach(function () {
        $this->assignedModuleDeclaration = null;
        $this->moduleAssignmentEnv       = null;

        $this->valueEvaluator = new class implements AstValueEvaluatorInterface {
            public array $calls = [];

            public function evaluate(AstNode $node, Environment $env): SassValue
            {
                $this->calls[] = [$node, $env];

                if ($node instanceof StringNode && $node->value === 'slash') {
                    return new SassNumber(2);
                }

                return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
            }
        };

        $this->moduleVariableAssigner = new class (
            $this,
        ) implements ModuleVariableAssignerInterface {
            public function __construct(private readonly object $testCase) {}

            public function assign(ModuleVarDeclarationNode $node, Environment $env): void
            {
                $this->testCase->assignedModuleDeclaration = $node;
                $this->testCase->moduleAssignmentEnv       = $env;
            }
        };

        $this->applier = new VariableDeclarationApplier(
            $this->moduleVariableAssigner,
            new VariableAssignment($this->valueEvaluator, new VariableResolver(mock(
                ValueEvaluatorInterface::class,
            ))),
        );
    });

    it(
        'applies local and global variable declarations through the evaluated value',
        function () {
            $env = new Environment();

            $localApplied = $this->applier->apply(
                new VariableDeclarationNode('local', new StringNode('slash')),
                $env,
            );
            $globalApplied = $this->applier->apply(
                new VariableDeclarationNode(
                    'global',
                    new StringNode('slash'),
                    true,
                ),
                $env,
            );

            expect($localApplied)->toBeTrue()
                ->and($globalApplied)->toBeTrue()
                ->and($env->getCurrentScope()->getVariable('local'))->toBeInstanceOf(
                    SassNumber::class,
                )
                ->and($env->getGlobalScope()->getVariable('global'))->toBeInstanceOf(
                    SassNumber::class,
                );
        },
    );

    it(
        'writes global defaults into the module target when the variable already exists there',
        function () {
            $env         = new Environment();
            $moduleScope = new Scope();

            $moduleScope->setVariableLocal('theme-color', new SassString('existing'));
            $env->getCurrentScope()->setModuleGlobalTarget($moduleScope);

            $applied = $this->applier->apply(
                new VariableDeclarationNode(
                    'theme-color',
                    new StringNode('slash'),
                    true,
                    true,
                ),
                $env,
            );

            expect($applied)->toBeTrue()
                ->and($moduleScope->getVariable('theme-color'))->toBeInstanceOf(
                    SassString::class,
                );

            /** @var SassString $value */
            $value = $moduleScope->getVariable('theme-color');

            expect($value->value)->toBe('existing')
                ->and($env->getGlobalScope()->hasVariable('theme-color'))->toBeFalse()
                ->and($this->valueEvaluator->calls)->toBe([]);
        },
    );

    it('writes global declarations through to the imported variable origin', function () {
        $env         = new Environment();
        $originScope = new Scope();

        $env->getCurrentScope()->trackImportedVariable(
            'imported',
            $originScope,
            'original',
        );

        $applied = $this->applier->apply(
            new VariableDeclarationNode(
                'imported',
                new StringNode('slash'),
                true,
            ),
            $env,
        );

        expect($applied)->toBeTrue()
            ->and($originScope->getVariable('original'))->toBeInstanceOf(SassNumber::class)
            ->and($env->getGlobalScope()->hasVariable('imported'))->toBeFalse();
    });

    it('keeps local declarations separate from a forwarded variable export', function () {
        $env         = new Environment();
        $originScope = new Scope();

        $env->getCurrentScope()->trackForwardedVariable(
            'forwarded',
            $originScope,
            'original',
        );

        $applied = $this->applier->apply(
            new VariableDeclarationNode('forwarded', new StringNode('slash')),
            $env,
        );

        expect($applied)->toBeTrue()
            ->and($originScope->hasVariable('original'))->toBeFalse()
            ->and($env->getCurrentScope()->getVariable('forwarded'))->toBeInstanceOf(
                SassNumber::class,
            );
    });

    it('delegates module variable declarations to the assigner', function () {
        $env  = new Environment();
        $node = new ModuleVarDeclarationNode(
            'theme',
            'accent',
            new StringNode('blue'),
        );

        $applied = $this->applier->apply($node, $env);

        expect($applied)->toBeTrue()
            ->and($this->assignedModuleDeclaration)->toBe($node)
            ->and($this->moduleAssignmentEnv)->toBe($env);
    });

    it('returns false for unsupported nodes', function () {
        $applied = $this->applier->apply(new StringNode('noop'), new Environment());

        expect($applied)->toBeFalse();
    });

    it('applies global and module variable declarations', function () {
        $context = new CompilerContext();
        $runtime = RuntimeFactory::createRuntime(context: $context);
        $applier = RuntimeFactory::createVariableDeclarationApplier(
            $runtime,
            $context->functionRegistry,
        );
        $env = new Environment();
        $moduleScope = new Scope();
        $moduleScope->setVariableLocal('accent', new SassString('initial'));

        $env->getCurrentScope()->addModule('theme', $moduleScope);

        $globalApplied = $applier->apply(
            new VariableDeclarationNode(
                'spacing',
                new NumberNode(8, 'px'),
                true,
            ),
            $env,
        );
        $moduleApplied = $applier->apply(
            new ModuleVarDeclarationNode(
                'theme',
                'accent',
                new StringNode('blue'),
            ),
            $env,
        );

        expect($globalApplied)->toBeTrue()
            ->and($moduleApplied)->toBeTrue()
            ->and($env->getGlobalScope()->getVariable('spacing'))->toBeInstanceOf(
                SassNumber::class,
            )
            ->and($moduleScope->getVariable('accent'))->toBeInstanceOf(SassString::class);

        /** @var SassNumber $spacing */
        $spacing = $env->getGlobalScope()->getVariable('spacing');
        /** @var SassString $accent */
        $accent = $moduleScope->getVariable('accent');

        expect($spacing->value)->toBe(8)
            ->and($accent->value)->toBe('blue');
    });

    it(
        'initializes an imported alias at the defining module without creating intermediate copies',
        function () {
            $env = new Environment();
            $origin = new Scope();
            $exports = new Scope();
            $origin->setVariableLocal('original', new SassNumber(3));
            $exports->trackForwardedVariable(
                'alias',
                $origin,
                'original',
            );
            $env->getCurrentScope()->trackImportedVariable(
                'imported',
                $exports,
                'alias',
            );

            $this->applier->apply(
                new VariableDeclarationNode(
                    'imported',
                    new StringNode('slash'),
                    true,
                ),
                $env,
            );

            expect($origin->getVariable('original'))->toEqual(new SassNumber(2))
                ->and($exports->getVariables())->toBe([])
                ->and($env->getCurrentScope()->getVariables())->toBe([])
                ->and($this->valueEvaluator->calls)->toHaveCount(1);
        },
    );

    it(
        'skips a global default against its destination while preserving a null local shadow',
        function () {
            $env = new Environment();
            $root = $env->getCurrentScope();
            $value = new SassNumber(3);
            $root->setVariableLocal('value', $value);
            $env->enterScope();
            $env->getCurrentScope()->setVariableLocal('value', SassNull::instance());

            $this->applier->apply(
                new VariableDeclarationNode(
                    'value',
                    new StringNode('slash'),
                    true,
                    true,
                ),
                $env,
            );

            expect($root->getVariable('value'))->toBe($value)
                ->and($env->getCurrentScope()->getVariable('value'))->toBeInstanceOf(
                    SassNull::class,
                )
                ->and($this->valueEvaluator->calls)->toBe([]);
        },
    );
});
