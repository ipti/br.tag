<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use InvalidArgumentException;

use function in_array;
use function trim;

/**
 * Claims normalizadas de um token da API (JWT), sem dependência do framework ou da biblioteca JWT.
 *
 * O parse/validação criptográfica do JWT entra no R3-API-03; este DTO fixa o contrato entre o
 * autenticador, o `ApiWebUser` e os controllers da API. Papéis RBAC não entram nas claims.
 */
final readonly class Claims
{
    /**
     * @param string       $subject   identificador do sujeito (`user:<id>` ou `client:<id>`)
     * @param SubjectKind  $kind      se o token pertence a uma pessoa (`user`) ou a um cliente M2M (`client`)
     * @param list<string> $scopes    escopos autorizados no token
     * @param string|null  $school    INEP da escola selecionada (opcional em tokens de cliente M2M)
     * @param int|null     $year      ano letivo selecionado (opcional em tokens de cliente M2M)
     * @param string|null  $sessionId identificador de sessão lógica (`sid`), quando houver
     */
    public function __construct(
        public string $subject,
        public SubjectKind $kind,
        public array $scopes = [],
        public ?string $school = null,
        public ?int $year = null,
        public ?string $sessionId = null,
    ) {
        if (trim($subject) === '') {
            throw new InvalidArgumentException('O subject das claims não pode ser vazio.');
        }

        if ($school !== null && trim($school) === '') {
            throw new InvalidArgumentException('O INEP da escola nas claims não pode ser string vazia.');
        }

        if ($year !== null && $year <= 0) {
            throw new InvalidArgumentException('O ano letivo nas claims precisa ser positivo.');
        }

        if ($sessionId !== null && trim($sessionId) === '') {
            throw new InvalidArgumentException('O sessionId das claims não pode ser string vazia.');
        }

        foreach ($scopes as $scope) {
            if (trim($scope) === '') {
                throw new InvalidArgumentException('Os escopos das claims não podem conter valores vazios.');
            }
        }
    }

    public function isMachine(): bool
    {
        return $this->kind === SubjectKind::Client;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
