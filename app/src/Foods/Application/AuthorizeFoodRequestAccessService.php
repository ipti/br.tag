<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestSchoolAccessPolicy;
use Tag\Foods\Infrastructure\Yii\FoodRequestRepository;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;

/**
 * Confere se a solicitação existe (`reference_id`) e se o cliente M2M tem permissão em `allowed_schools`
 * para todas as escolas vinculadas à solicitação.
 */
final class AuthorizeFoodRequestAccessService
{
    public function __construct(
        private readonly FoodRequestRepository $requests,
        private readonly FoodRequestSchoolAccessPolicy $policy,
    ) {
    }

    /**
     * @param list<string>|null $allowedSchools `null` = todas as escolas do tenant
     *
     * @throws NotFoundException     quando a solicitação não existe para o `reference_id` informado
     * @throws AccessDeniedException quando alguma escola da solicitação está fora de `allowed_schools` (403)
     */
    public function assertAllowed(string $referenceId, ?array $allowedSchools): FoodRequestData
    {
        $request = $this->requests->findByReferenceId($referenceId);
        if (!$request instanceof FoodRequestData) {
            throw new NotFoundException('Nao foi possivel encontrar uma solicitacao com esse id');
        }

        $requestSchools = $this->requests->findSchoolIneps($request->id);
        if (!$this->policy->isAllowed($allowedSchools, $requestSchools)) {
            throw new AccessDeniedException('Cliente não autorizado para as escolas desta solicitação.', 403);
        }

        return $request;
    }
}
