<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

spl_autoload_register(
    static function (string $class): void {
        if ($class === 'Bugo\\SCSS\\Parser' || str_starts_with(
            $class,
            'Bugo\\SCSS\\Parser\\Normalizers\\',
        )) {
            throw new LogicException(
                'Compiler loaded concrete syntax implementation instead of the contract',
            );
        }
    },
    true,
    true,
);

$parser = new class implements Bugo\SCSS\StylesheetParserInterface, Bugo\SCSS\ExpressionParserInterface {
    public array $stylesheets = [];
    public array $expressions = [];

    public ?Bugo\SCSS\Parser\Exceptions\SyntaxException $lastError = null;

    public function parse(
        string $source,
        Bugo\SCSS\Parser\ParseOptions $options = new Bugo\SCSS\Parser\ParseOptions(),
    ): Bugo\SCSS\Parser\ParsedStylesheet {
        $this->stylesheets[] = [
            $source,
            $options->syntax->value,
            $options->trackSourceLocations,
        ];

        if ($source === 'stylesheet-error') {
            $this->lastError = new Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException(
                'rule',
                'end',
                3,
                5,
            );

            throw $this->lastError;
        }

        return new Bugo\SCSS\Parser\ParsedStylesheet(new Bugo\SCSS\Nodes\RootNode([
            new Bugo\SCSS\Nodes\RuleNode('.from-contract', [
                new Bugo\SCSS\Nodes\DeclarationNode('width', new Bugo\SCSS\Nodes\StringNode(
                    '#{dynamic}',
                )),
            ]),
        ]), '.from-contract { width: #{dynamic}; }');
    }

    public function parseInlineExpression(
        string $expr,
        Bugo\SCSS\Parser\ParseOptions $options = new Bugo\SCSS\Parser\ParseOptions(),
    ): Bugo\SCSS\Nodes\AstNode {
        $this->expressions[] = [$expr, $options->syntax->value];

        if ($expr === 'expression-error') {
            $this->lastError = new Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException(
                'value',
                'end',
                7,
                9,
            );

            throw $this->lastError;
        }

        return new Bugo\SCSS\Nodes\NumberNode(7, 'px');
    }
};

$compiler = new Bugo\SCSS\Compiler(parser: $parser);
$css      = $compiler->compileString('the input is supplied by the parser contract');

if (! str_contains($css, '.from-contract') || ! str_contains(
    $css,
    'width: 7px;',
) || $parser->expressions !== [['dynamic', 'scss']]) {
    throw new LogicException('Compiler did not consume shared AST/expression contracts');
}

$compiler->compileString('plain CSS input', Bugo\SCSS\Parser\Syntax::CSS);
$compiler->compileString(".sass\n  width: 1px", Bugo\SCSS\Parser\Syntax::SASS);

if (
    $parser->stylesheets[1][1] !== 'css'
    || $parser->stylesheets[2][1] !== 'sass'
    || $parser->stylesheets[2][0] !== ".sass\n  width: 1px"
) {
    throw new LogicException('Raw source or explicit syntax contract failed');
}

$syntaxError = null;

try {
    $compiler->compileString('stylesheet-error');
} catch (Bugo\SCSS\Exceptions\CompilationSyntaxException $error) {
    $syntaxError = $error;
}

if (
    $syntaxError === null
    || $syntaxError->sourceLine !== 3
    || $syntaxError->sourceColumn !== 5
    || $syntaxError->getPrevious() !== $parser->lastError
    || $syntaxError->getMessage() !== $parser->lastError->getMessage()
) {
    throw new LogicException('Stylesheet syntax boundary failed');
}

$frontend        = new Bugo\SCSS\Services\CompilerFrontend($parser);
$expressionError = null;

try {
    $frontend->parseInlineExpression('expression-error');
} catch (Bugo\SCSS\Exceptions\CompilationSyntaxException $error) {
    $expressionError = $error;
}

if (
    $expressionError === null
    || $expressionError->sourceLine !== 7
    || $expressionError->sourceColumn !== 9
    || $expressionError->getPrevious() !== $parser->lastError
    || $expressionError->getMessage() !== $parser->lastError->getMessage()
) {
    throw new LogicException('Expression syntax boundary failed');
}

if ($compiler->compileString(
    'the input is supplied by the parser contract',
) !== $css || class_exists('Bugo\\SCSS\\Parser', false)) {
    throw new LogicException('Recovery or concrete parser independence failed');
}

echo json_encode(
    [
        'sharedAst' => true, 'expressionContract' => true, 'plainCss' => true, 'sassContract' => true, 'syntaxBridge' => true, 'recovery' => true, 'concreteParserLoaded' => false],
    JSON_THROW_ON_ERROR,
);
