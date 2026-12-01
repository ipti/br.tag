<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use InvalidArgumentException;

use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Resposta HTTP imutável produzida por controllers da API e emitida pela `ApiWebApplication`.
 *
 * Permite que `ApiController::renderJson()` / `renderProblem()` (R3-API-02 em diante) devolvam
 * a resposta sem chamar `echo`, `exit` nem `Yii::app()->end()`.
 */
final readonly class ApiResponse
{
    public const string JSON_CONTENT_TYPE = 'application/json; charset=utf-8';

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $body = '',
        public array $headers = [],
    ) {
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException('O status de ApiResponse precisa estar entre 100 e 599.');
        }
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] = self::JSON_CONTENT_TYPE;

        return new self(
            status: $status,
            body: json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            headers: $headers,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    public static function problem(ProblemDetails $problem, array $headers = []): self
    {
        $headers['Content-Type'] = ProblemDetails::CONTENT_TYPE;

        return new self(
            status: $problem->status,
            body: $problem->toJson(),
            headers: $headers,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    public static function noContent(array $headers = []): self
    {
        return new self(status: 204, body: '', headers: $headers);
    }
}
