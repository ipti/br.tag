<?php

declare(strict_types=1);

namespace Tag\Foods\Domain;

use function array_diff;

/**
 * Política de autorização por escola (`api_client.allowed_schools`) para solicitações de alimentos.
 *
 * Regras (R3-API-05):
 * - `allowedSchools === null` → cliente irrestrito (acesso a todas as escolas do tenant);
 * - `allowedSchools !== null` → postura fail-closed: exige ao menos uma escola vinculada à solicitação e
 *   que TODAS as escolas da solicitação estejam presentes em `allowedSchools`.
 */
final class FoodRequestSchoolAccessPolicy
{
    /**
     * @param list<string>|null $allowedSchools escolas permitidas ao `api_client` (`null` = todas)
     * @param list<string>      $requestSchools códigos INEP vinculados à solicitação (`food_request_vs_school_identification`)
     */
    public function isAllowed(?array $allowedSchools, array $requestSchools): bool
    {
        if ($allowedSchools === null) {
            return true;
        }

        return $allowedSchools !== []
            && $requestSchools !== []
            && array_diff($requestSchools, $allowedSchools) === [];
    }
}
