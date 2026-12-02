<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Foods\Domain\ReceivedItemsCompletionPolicy;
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
 * O agricultor entregou uma quantidade de um alimento de uma solicitação
 * (`FoodrequestController::actionUpdateReceivedFoods`).
 *
 * Comportamento decidido no R3-FOODS-03 (não preserva os defeitos do legado):
 * - CPF de agricultor inexistente: 422, nada é gravado e o status não muda (antes gravava `farmer_fk` NULL);
 * - a solicitação só é finalizada quando, para cada alimento pedido e em cada unidade, a soma recebida alcança a
 *   quantidade pedida (`ReceivedItemsCompletionPolicy`); o legado finalizava com recebimento parcial;
 * - se o item não puder ser gravado, a solicitação não é finalizada e a resposta é de erro (o legado ignorava a
 *   falha e podia responder sucesso);
 * - o item e a finalização são gravados numa transação: se a mudança de status falhar, o item recebido também não
 *   fica (assim o reenvio do br-nham não soma a mesma entrega duas vezes).
 *
 * O `UserContext` faz parte do contrato dos services; a regra daqui não depende de quem chama.
 */
final class RegisterReceivedItemService
{
    public function __construct(
        private readonly FoodRequestRepository $requests,
        private readonly FarmerRegisterRepository $farmers,
        private readonly FoodCatalogRepository $foods,
        private readonly FoodRequestItemRepository $items,
        private readonly ReceivedItemsCompletionPolicy $completion,
        private readonly TransactionManager $transactions,
    ) {
    }

    /**
     * @throws NotFoundException         a solicitação não existe
     * @throws ValidationFailedException o CPF ou o alimento não existe, ou o status não pôde ser gravado
     * @throws BusinessRuleException     o item não pôde ser gravado
     */
    public function handle(RegisterReceivedItemInput $input, UserContext $user): RegisterReceivedItemResult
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

        return $this->transactions->transactional(function () use ($input, $request, $farmerId): RegisterReceivedItemResult {
            $itemId = $this->items->saveReceivedReturningId(
                $request->id,
                $input->foodId,
                $farmerId,
                $input->amount,
                $input->measurementUnit,
            );
            if ($itemId === null) {
                throw new BusinessRuleException('Não foi possível registrar o alimento');
            }

            $finished = $this->completion->isComplete(
                $this->items->findRequested($request->id),
                $this->items->findReceived($request->id),
            );
            if (!$finished) {
                return new RegisterReceivedItemResult(false, $itemId, $request->status);
            }

            $errors = $this->requests->updateStatus($request->id, FoodRequestStatus::Finished);
            if ($errors !== []) {
                throw new ValidationFailedException($errors, 'Não foi possível modificar o status da solicitação');
            }

            return new RegisterReceivedItemResult(true, $itemId, FoodRequestStatus::Finished->value);
        });
    }
}
