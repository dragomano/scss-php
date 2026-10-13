<?php

declare(strict_types=1);

require __DIR__ . '/ParserManifest.php';

$sourceRoot = dirname(__DIR__, 2) . '/src/';
$classMap   = Tests\Support\ParserManifest::classMap();

spl_autoload_register(static function (string $class) use ($sourceRoot, $classMap): void {
    if (! isset($classMap[$class])) {
        throw new LogicException('Dependency outside parser manifest: ' . $class);
    }

    require $sourceRoot . $classMap[$class];
});

foreach ($classMap as $class => $file) {
    if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)) {
        throw new LogicException('Manifest type does not match its file: ' . $class);
    }

    if (str_starts_with($class, 'Bugo\\SCSS\\Nodes\\') && method_exists($class, 'accept')) {
        throw new LogicException('Compilation visitor remains in syntax: ' . $class);
    }
}

$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new LogicException($message);
    }
};

$parser = new Bugo\SCSS\Parser();
$scss   = $parser->parse('.a { width: 1px; }');

$check($scss->children[0] instanceof Bugo\SCSS\Nodes\RuleNode, 'Missing SCSS rule');
$check($scss->children[0]->children[0]->value instanceof Bugo\SCSS\Nodes\NumberNode, 'Missing SCSS value');

$unicode = $parser->parse('.a { content: "\41 café"; }');

$check($unicode->children[0]->children[0]->value->value === 'Acafé', 'Unicode escape decoding failed');

$css = $parser->parse('.a { width: calc(1px + 2px); }', new Bugo\SCSS\Parser\ParseOptions(plainCss: true));

$check($css->children[0]->children[0]->value instanceof Bugo\SCSS\Nodes\FunctionNode, 'Plain CSS calculation was evaluated');
$check($parser->parseInlineExpression('1px')->value === 1, 'Expression contract failed');

$parser->parse(".a { width: 1px; }\n.b { width: 2px; }", new Bugo\SCSS\Parser\ParseOptions(trackSourceLocations: false));

$check($parser->parse(".a { width: 1px; }\n.b { width: 2px; }")->children[1]->line === 2, 'Options leaked between calls');

$first = $parser->parseInlineExpression('173px');
$first->value = 999;

$check($parser->parseInlineExpression('173px')->value === 173, 'Mutable AST cache is shared');

$tree = $parser->parse(<<<'SCSS'
@mixin example($argument: custom(1px)) {
  @if true { @content; }
  @else if false { @warn "unused"; }
  @else { @error "unused"; }
}
.a { @include example(2px) { color: red; } }
SCSS);

$mixin  = $tree->children[0];
$branch = $mixin->body[0];

$check($mixin->arguments[0]->defaultValue instanceof Bugo\SCSS\Nodes\FunctionNode, 'Missing default expression');
$check($branch->elseIfBranches[0]->body[0] instanceof Bugo\SCSS\Nodes\WarnNode, 'Missing else-if branch');
$check($branch->elseBody[0] instanceof Bugo\SCSS\Nodes\ErrorNode, 'Missing else branch');
$check($tree->getChildren() === $tree->children, 'Root structural traversal failed');
$check(count($branch->getChildren()) === 2, 'Prescan child semantics changed');
$check($tree->children[1]->children[0]->contentBlock[0] instanceof Bugo\SCSS\Nodes\DeclarationNode, 'Missing content block');

$stream = new Bugo\SCSS\Lexer\TokenStream([
    new Bugo\SCSS\Lexer\Token(Bugo\SCSS\Lexer\TokenType::SEMICOLON, ';', 2, 8),
    new Bugo\SCSS\Lexer\Token(Bugo\SCSS\Lexer\TokenType::EOF, '', 2, 9),
]);

$syntaxError = false;

try {
    $stream->expect(Bugo\SCSS\Lexer\TokenType::STRING);
} catch (Bugo\SCSS\Parser\Exceptions\SyntaxException $error) {
    $syntaxError = $error->sourceLine === 2 && $error->sourceColumn === 8;
}

$check($syntaxError, 'Independent syntax error coordinates failed');

$outside = [];

foreach (get_included_files() as $file) {
    if (str_contains(str_replace('\\', '/', $file), '/vendor/')) {
        $outside[] = $file;
    }
}

$check($outside === [], 'Vendor autoload was used');

foreach (array_merge(get_declared_classes(), get_declared_interfaces(), get_declared_traits()) as $class) {
    if (str_starts_with($class, 'Bugo\\SCSS\\') && ! isset($classMap[$class])) {
        throw new LogicException('Loaded type outside manifest: ' . $class);
    }
}

echo json_encode(['types' => count($classMap), 'scss' => true, 'plainCss' => true, 'expressions' => true, 'optionsIsolation' => true, 'astIsolation' => true, 'structure' => true, 'syntaxErrors' => true, 'vendorFiles' => 0], JSON_THROW_ON_ERROR);
