<?php

declare(strict_types=1);

namespace Tests\Support;

use function str_replace;
use function substr;

final class ParserManifest
{
    /** @var list<string> */
    public const FILES = [
        'ExpressionParserInterface.php',
        'Lexer/Token.php',
        'Lexer/TokenStream.php',
        'Lexer/TokenType.php',
        'Lexer/Tokenizer.php',
        'Nodes/ArgumentListNode.php',
        'Nodes/ArgumentNode.php',
        'Nodes/AstNode.php',
        'Nodes/AtRootNode.php',
        'Nodes/BooleanNode.php',
        'Nodes/ColorNode.php',
        'Nodes/CommentNode.php',
        'Nodes/ContentNode.php',
        'Nodes/DebugNode.php',
        'Nodes/DeclarationNode.php',
        'Nodes/DeprecatedExpressionNode.php',
        'Nodes/DiagnosticNode.php',
        'Nodes/DirectiveNode.php',
        'Nodes/EachNode.php',
        'Nodes/ElseIfNode.php',
        'Nodes/ErrorNode.php',
        'Nodes/ExtendNode.php',
        'Nodes/ForNode.php',
        'Nodes/ForwardNode.php',
        'Nodes/FunctionDeclarationNode.php',
        'Nodes/FunctionNode.php',
        'Nodes/HasChildren.php',
        'Nodes/HasLayoutPosition.php',
        'Nodes/HasSourcePosition.php',
        'Nodes/IfNode.php',
        'Nodes/ImportNode.php',
        'Nodes/IncludeNode.php',
        'Nodes/ListNode.php',
        'Nodes/MapNode.php',
        'Nodes/MapPair.php',
        'Nodes/MixinNode.php',
        'Nodes/ModuleVarDeclarationNode.php',
        'Nodes/NamedArgumentNode.php',
        'Nodes/NullNode.php',
        'Nodes/NumberNode.php',
        'Nodes/ReturnNode.php',
        'Nodes/RootNode.php',
        'Nodes/RuleNode.php',
        'Nodes/SourcePosition.php',
        'Nodes/SpreadArgumentNode.php',
        'Nodes/StatementNode.php',
        'Nodes/StringNode.php',
        'Nodes/SupportsNode.php',
        'Nodes/UseNode.php',
        'Nodes/VariableDeclarationNode.php',
        'Nodes/VariableReferenceNode.php',
        'Nodes/WarnNode.php',
        'Nodes/WhileNode.php',
        'Parser.php',
        'Parser/CallableDirectiveParser.php',
        'Parser/CallableDirectiveParsingContextInterface.php',
        'Parser/CallableDirectiveValueContextInterface.php',
        'Parser/DirectiveParser.php',
        'Parser/Exceptions/DirectiveOrderException.php',
        'Parser/Exceptions/SassSyntaxException.php',
        'Parser/Exceptions/SyntaxException.php',
        'Parser/Exceptions/UnexpectedTokenException.php',
        'Parser/FunctionCallParser.php',
        'Parser/FunctionCallParsingContextInterface.php',
        'Parser/InlineValueParserInterface.php',
        'Parser/ModuleDirectiveContextInterface.php',
        'Parser/ModuleDirectiveParser.php',
        'Parser/Normalizers/NoOpNormalizer.php',
        'Parser/Normalizers/NormalizerPipeline.php',
        'Parser/Normalizers/SassNormalizer.php',
        'Parser/Normalizers/SourceNormalizer.php',
        'Parser/ParseOptions.php',
        'Parser/ParsedStylesheet.php',
        'Parser/ParsingSession.php',
        'Parser/RuleParser.php',
        'Parser/RuleParserContextInterface.php',
        'Parser/RuleParserValueContextInterface.php',
        'Parser/SassSourcePositions.php',
        'Parser/SourceSpan.php',
        'Parser/SourceTracking.php',
        'Parser/Support/CssColorLiteral.php',
        'Parser/Support/CssNamedColors.php',
        'Parser/Support/NameHelper.php',
        'Parser/Support/StringEscapeDecoder.php',
        'Parser/Support/StringHelper.php',
        'Parser/Syntax.php',
        'Parser/TokenStreamHelper.php',
        'Parser/ValueParser.php',
        'StylesheetParserInterface.php',
    ];

    /** @return array<string, string> */
    public static function classMap(): array
    {
        $classes = [];

        foreach (self::FILES as $file) {
            $classes['Bugo\\SCSS\\' . str_replace(
                '/',
                '\\',
                substr(
                    $file,
                    0,
                    -4,
                ),
            )] = $file;
        }

        return $classes;
    }
}
