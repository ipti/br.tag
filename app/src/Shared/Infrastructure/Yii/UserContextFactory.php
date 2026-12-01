<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CAuthItem;
use CWebUser;
use IAuthManager;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Yii;

use function array_keys;
use function array_map;
use function ctype_digit;
use function is_int;
use function is_string;
use function trim;

/**
 * Monta o UserContext da sessão web a partir de `Yii::app()->user` e do RBAC (`authManager`).
 *
 * Lê os mesmos estados que o `UserIdentity` grava no login (`loginInfos`, um `LoginInfo`, e `school`) e o `year`, e
 * devolve só o necessário. Uma sessão antiga, com o registro `Users` em `loginInfos`, é recusada.
 */
final class UserContextFactory
{
    /**
     * @param CWebUser|null    $user        usuário da sessão; sem ele, usa `Yii::app()->user`
     * @param IAuthManager|null $authManager RBAC; sem ele, usa `Yii::app()->authManager`
     */
    public function __construct(
        private readonly ?CWebUser $user = null,
        private readonly ?IAuthManager $authManager = null,
    ) {
    }

    /**
     * @throws AccessDeniedException quando não há usuário autenticado
     */
    public function create(): UserContext
    {
        $user = $this->user ?? Yii::app()->user;

        if ($user->getIsGuest()) {
            throw new AccessDeniedException('Usuário não autenticado.');
        }

        $loginInfos = $user->getState('loginInfos');
        if (!$loginInfos instanceof LoginInfo) {
            throw new AccessDeniedException('Sessão inválida: faça login novamente.');
        }

        // O id pode vir como string (o PDO com `emulatePrepare` devolve inteiros como texto).
        $rawId = $loginInfos->id;
        if (is_string($rawId) && !ctype_digit($rawId)) {
            throw new AccessDeniedException('Sessão inválida: faça login novamente.');
        }

        $userId = (int) $rawId;
        $authManager = $this->authManager ?? Yii::app()->authManager;
        // O nome de um papel numérico (ex.: "123") vira chave inteira no array; `strval` devolve sempre texto.
        $roles = array_map(
            strval(...),
            array_keys($authManager->getAuthItems(CAuthItem::TYPE_ROLE, $userId)),
        );

        return new UserContext(
            userId: $userId,
            isMachine: false,
            school: self::parseSchool($user->getState('school')),
            year: self::parseYear($user->getState('year')),
            roles: $roles,
            scopes: [],
        );
    }

    private static function parseSchool(mixed $school): ?string
    {
        if (is_int($school)) {
            return (string) $school;
        }

        if (is_string($school) && trim($school) !== '') {
            return $school;
        }

        return null;
    }

    private static function parseYear(mixed $year): ?int
    {
        if (is_int($year)) {
            return $year;
        }

        if (is_string($year) && ctype_digit($year)) {
            return (int) $year;
        }

        return null;
    }
}
