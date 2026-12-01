<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use InvalidArgumentException;

use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Resposta de erro no formato RFC 9457 (`application/problem+json`).
 *
 * Pura: não depende do Yii nem escreve cabeçalhos/saída. A `ApiWebApplication`
 * (e futuramente o `ApiController`) converte este objeto na resposta HTTP.
 */
final readonly class ProblemDetails
{
    public const string CONTENT_TYPE = 'application/problem+json';

    /** @var array<int, string> */
    private const array DEFAULT_TITLES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        422 => 'Unprocessable Entity',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
    ];

    /**
     * @param array<string, list<string>>|null $errors erros de validação por campo (extensão RFC 9457 para 422)
     */
    public function __construct(
        public int $status,
        public string $title,
        public ?string $detail = null,
        public ?string $instance = null,
        public string $type = 'about:blank',
        public ?array $errors = null,
    ) {
        if ($status < 400 || $status > 599) {
            throw new InvalidArgumentException('O status de ProblemDetails precisa estar entre 400 e 599.');
        }

        if ($title === '') {
            throw new InvalidArgumentException('O título de ProblemDetails não pode ser vazio.');
        }

        if ($type === '') {
            throw new InvalidArgumentException('O tipo de ProblemDetails não pode ser vazio.');
        }
    }

    /**
     * @param array<string, list<string>>|null $errors
     */
    public static function fromStatus(
        int $status,
        ?string $detail = null,
        ?string $instance = null,
        string $type = 'about:blank',
        ?array $errors = null,
    ): self {
        return new self(
            status: $status,
            title: self::titleForStatus($status),
            detail: $detail,
            instance: $instance,
            type: $type,
            errors: $errors,
        );
    }

    public static function titleForStatus(int $status): string
    {
        return self::DEFAULT_TITLES[$status] ?? ($status >= 500 ? 'Internal Server Error' : 'Error');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = [
            'type' => $this->type,
            'title' => $this->title,
            'status' => $this->status,
        ];

        if ($this->detail !== null && $this->detail !== '') {
            $payload['detail'] = $this->detail;
        }

        if ($this->instance !== null && $this->instance !== '') {
            $payload['instance'] = $this->instance;
        }

        if ($this->errors !== null && $this->errors !== []) {
            $payload['errors'] = $this->errors;
        }

        return $payload;
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
