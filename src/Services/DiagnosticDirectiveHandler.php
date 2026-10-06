<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;

use function get_object_vars;
use function is_int;

final readonly class DiagnosticDirectiveHandler implements DiagnosticDirectiveHandlerInterface
{
    public function __construct(
        private Style $style,
        private DiagnosticMessageEvaluator $messageEvaluator,
        private AstValueFormatterInterface $formatter,
        private DiagnosticService $diagnostics,
    ) {}

    public function handle(DiagnosticType $type, AstNode $message, Environment $env, ?AstNode $statement = null): void
    {
        if ($type === DiagnosticType::ERROR) {
            $this->handleError($message, $env, $statement);
        }

        [$text, $line, $column] = $this->buildPayload($type, $message, $env, $statement);

        $this->diagnostics->log($type, $text, $line, $column);
    }

    public function handleError(AstNode $message, Environment $env, ?AstNode $statement = null): never
    {
        [$text, $line, $column] = $this->buildPayload(DiagnosticType::ERROR, $message, $env, $statement);

        $this->diagnostics->error($text, $line, $column);
    }

    /**
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function buildPayload(
        DiagnosticType $type,
        AstNode $message,
        Environment $env,
        ?AstNode $statement,
    ): array {
        $compressColors = $type === DiagnosticType::DEBUG && $this->style === Style::COMPRESSED;
        $evaluated      = $this->messageEvaluator->evaluate($message, $env, $compressColors);
        $formatted      = $this->formatter->format($evaluated, $env);
        $text           = $this->extractMessage($type, $evaluated, $formatted);

        [$line, $column] = $this->extractLocation($statement);

        return [$text, $line, $column];
    }

    private function extractMessage(DiagnosticType $type, AstNode $evaluated, string $formatted): string
    {
        if ($evaluated instanceof NullNode) {
            return $type === DiagnosticType::WARNING ? '' : 'null';
        }

        if ($evaluated instanceof BooleanNode) {
            return (string) $evaluated;
        }

        return $evaluated instanceof StringNode ? $evaluated->value : $formatted;
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function extractLocation(?AstNode $statement): array
    {
        if ($statement === null) {
            return [null, null];
        }

        $data = get_object_vars($statement);

        return [
            isset($data['line']) && is_int($data['line']) ? $data['line'] : null,
            isset($data['column']) && is_int($data['column']) ? $data['column'] : null,
        ];
    }
}
