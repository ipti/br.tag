<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use function in_array;

/**
 * Quem está executando a operação, no mesmo formato para a web (sessão) e para a API (token).
 *
 * Os services recebem este objeto em vez de ler `Yii::app()->user`. Ele nunca carrega a senha nem o registro
 * `Users` inteiro: só o que um service precisa para decidir e para registrar a autoria.
 */
final readonly class UserContext
{
    /**
     * @param int          $userId    id do usuário (`users.id`)
     * @param bool         $isMachine true quando quem chama é uma integração (API com client credentials)
     * @param string|null  $school    INEP da escola escolhida na sessão; null se não houver
     * @param int|null     $year      ano letivo escolhido na sessão; null se não houver
     * @param list<string> $roles     nomes dos papéis do RBAC (`auth_item` do tipo 2)
     * @param list<string> $scopes    escopos do token; vazio na sessão
     */
    public function __construct(
        public int $userId,
        public bool $isMachine,
        public ?string $school,
        public ?int $year,
        public array $roles,
        public array $scopes,
    ) {
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
