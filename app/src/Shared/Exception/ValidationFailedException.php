<?php

declare(strict_types=1);

namespace Tag\Shared\Exception;

use Throwable;

/**
 * A entrada é inválida. Carrega os erros por campo. HTTP 422.
 */
final class ValidationFailedException extends TagException
{
    /**
     * @param array<string, list<string>> $errors mensagens de erro indexadas pelo nome do campo
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'Os dados enviados são inválidos.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function forField(string $field, string $message): self
    {
        return new self([$field => [$message]]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
