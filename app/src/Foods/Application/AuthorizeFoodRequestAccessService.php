<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestSchoolAccessPolicy;
use Tag\Foods\Infrastructure\Yii\FoodRequestRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;

/**
 * Confere se o ator é um cliente M2M, se a solicitação existe (`reference_id`) e se `allowed_schools`
 * autoriza todas as escolas vinculadas à solicitação.
 */
final class AuthorizeFoodRequestAccessService
{
    public function __construct(
        private readonly FoodRequestRepository $requests,
        private readonly FoodRequestSchoolAccessPolicy $policy,
    ) {
    }

    /**
     * @throws AccessDeniedException quando o ator não é M2M ou alguma escola da solicitação está fora de `allowed_schools` (403)
     * @throws NotFoundException     quando a solicitação não existe para o `reference_id` informado
     */
    public function handle(AuthorizeFoodRequestAccessInput $input, UserContext $user): AuthorizeFoodRequestAccessResult
    {
        if (!$user->isMachine) {
            throw new AccessDeniedException('Endpoint exclusivo para clientes M2M.', 403);
        }

        $request = $this->requests->findByReferenceId($input->requestReferenceId);
        if (!$request instanceof FoodRequestData) {
            throw new NotFoundException('Nao foi possivel encontrar uma solicitacao com esse id');
        }

        $requestSchools = $this->requests->findSchoolIneps($request->id);
        if (!$this->policy->isAllowed($input->allowedSchools, $requestSchools)) {
            throw new AccessDeniedException('Cliente não autorizado para as escolas desta solicitação.', 403);
        }

        return new AuthorizeFoodRequestAccessResult($request);
    }
}
