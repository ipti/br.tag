<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Foods\Infrastructure\Yii\FarmerRegisterRepository;
use Tag\Foods\Infrastructure\Yii\FoodCatalogRepository;
use Tag\Foods\Infrastructure\Yii\FoodRequestItemRepository;
use Tag\Foods\Infrastructure\Yii\FoodRequestRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

/**
 * O agricultor aceitou fornecer um alimento de uma solicitação (`FoodrequestController::actionUpdateAcceptedFoods`).
 *
 * Comportamento decidido no R3-FOODS-03 (não preserva os defeitos do legado):
 * - CPF de agricultor inexistente: 422, nada é gravado e o status não muda (antes gravava `farmer_fk` NULL);
 * - o item aceito e a mudança de status para "Aceita por agricultor" são gravados juntos, numa transação: se um
 *   falhar, nenhum fica;
 * - reenviar o mesmo aceite (mesma solicitação, alimento e agricultor) é idempotente: responde sucesso sem gravar
 *   um segundo item e sem mexer no status de um pedido que já passou de "Enviada para agricultores". A quantidade
 *   do reenvio é descartada: vale a do primeiro aceite.
 *
 * O `UserContext` faz parte do contrato dos services (a API do R3-API-05 passa o da integração e confere o escopo
 * `foods.requests:write` no controller dela); a regra daqui não depende de quem chama.
 */
final class RegisterAcceptedItemService
{
    public function __construct(
        private readonly FoodRequestRepository $requests,
        private readonly FarmerRegisterRepository $farmers,
        private readonly FoodCatalogRepository $foods,
        private readonly FoodRequestItemRepository $items,
        private readonly TransactionManager $transactions,
    ) {
    }

    /**
     * @throws NotFoundException         a solicitação não existe
     * @throws ValidationFailedException o CPF ou o alimento não existe, ou o status não pôde ser gravado
     * @throws BusinessRuleException     o item não pôde ser gravado
     */
    public function handle(RegisterAcceptedItemInput $input, UserContext $user): RegisterAcceptedItemResult
    {
        $request = $this->requests->findByReferenceId($input->requestReferenceId);
        if (!$request instanceof FoodRequestData) {
            throw new NotFoundException('Nao foi possivel encontrar uma solicitacao com esse id');
        }

        $farmerId = $this->farmers->findIdByCpf($input->farmerCpf);
        if ($farmerId === null) {
            throw new ValidationFailedException(
                ['farmerCpf' => ['Nenhum agricultor cadastrado com esse CPF.']],
                'Nao foi possivel encontrar um agricultor com esse CPF',
            );
        }

        if (!$this->foods->exists($input->foodId)) {
            throw new ValidationFailedException(
                ['foodId' => ['Nenhum alimento cadastrado com esse identificador.']],
                'Nao foi possivel encontrar um alimento com esse id',
            );
        }

        return $this->transactions->transactional(function () use ($input, $request, $farmerId): RegisterAcceptedItemResult {
            $existingId = $this->items->findAcceptedId($request->id, $input->foodId, $farmerId);
            $recorded = $existingId === null;
            $itemId = $existingId ?? $this->items->saveAcceptedReturningId(
                $request->id,
                $input->foodId,
                $farmerId,
                $input->amount,
                $input->measurementUnit,
            );

            if ($itemId === null) {
                throw new BusinessRuleException('Não foi possível registrar que o alimento foi aceito');
            }

            // Reenvio do mesmo aceite: não grava item e não mexe no status, para um pedido já adiante no fluxo (por
            // exemplo `Finalizada`) não voltar para `Aceita por agricultor`. Só o repara se ainda estiver no status
            // inicial (item gravado, mas status não, o que o legado sem transação podia deixar).
            if (!$recorded && $request->status !== FoodRequestStatus::Sent->value) {
                return new RegisterAcceptedItemResult(
                    false,
                    FoodRequestStatus::tryFrom($request->status) ?? FoodRequestStatus::Accepted,
                    $itemId,
                );
            }

            $errors = $this->requests->updateStatus($request->id, FoodRequestStatus::Accepted);
            if ($errors !== []) {
                throw new ValidationFailedException($errors, 'Não foi possível modificar o status da solicitação');
            }

            return new RegisterAcceptedItemResult($recorded, FoodRequestStatus::Accepted, $itemId);
        });
    }
}
