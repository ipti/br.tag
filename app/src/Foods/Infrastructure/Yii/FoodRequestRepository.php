<?php

declare(strict_types=1);

namespace Tag\Foods\Infrastructure\Yii;

use FoodRequest;
use FoodRequestVsSchoolIdentification;
use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;

use function in_array;
use function is_array;
use function is_string;
use function trim;

/**
 * Repositório Yii da solicitação de alimentos (`food_request`).
 *
 * Devolve só DTOs (nenhum ActiveRecord sai de `Infrastructure/Yii`). Não é `final` para os testes unitários
 * substituírem por uma versão em memória, mantendo o autowiring do PHP-DI.
 */
class FoodRequestRepository
{
    /**
     * A solicitação pelo `reference_id` que o br-nham conhece (não pelo id interno).
     */
    public function findByReferenceId(string $referenceId): ?FoodRequestData
    {
        FoodsModels::load();
        $record = FoodRequest::model()->findByAttributes(['reference_id' => $referenceId]);
        if (!$record instanceof FoodRequest) {
            return null;
        }

        return new FoodRequestData(ModelValue::int($record->getAttribute('id')), $referenceId, ModelValue::string($record->getAttribute('status')));
    }

    /**
     * Códigos INEP das escolas vinculadas à solicitação (`food_request_vs_school_identification`).
     *
     * @return list<string>
     */
    public function findSchoolIneps(int $requestId): array
    {
        FoodsModels::load();
        $links = FoodRequestVsSchoolIdentification::model()->findAllByAttributes(
            ['food_request_fk' => $requestId],
            ['order' => 'school_fk ASC'],
        );

        $schools = [];
        foreach ($links as $link) {
            $inep = trim(ModelValue::string($link->getAttribute('school_fk')));
            if ($inep !== '' && !in_array($inep, $schools, true)) {
                $schools[] = $inep;
            }
        }

        return $schools;
    }

    /**
     * Grava o novo status da solicitação.
     *
     * @return array<string, list<string>> os erros de validação por campo; vazio quando gravou
     */
    public function updateStatus(int $requestId, FoodRequestStatus $status): array
    {
        FoodsModels::load();
        $record = FoodRequest::model()->findByPk($requestId);
        if (!$record instanceof FoodRequest) {
            return ['id' => ['A solicitação não existe mais.']];
        }

        $record->status = $status->value;
        if ($record->save()) {
            return [];
        }

        $errors = [];
        foreach ($record->getErrors() as $field => $messages) {
            if (!is_array($messages)) {
                continue;
            }
            $list = [];
            foreach ($messages as $message) {
                if (is_string($message)) {
                    $list[] = $message;
                }
            }
            $errors[(string) $field] = $list;
        }

        // `save()` pode falhar sem erro de validação (o `beforeSave` do TagModel, por exemplo): o chamador precisa de
        // pelo menos uma mensagem para saber que não gravou.
        return $errors !== [] ? $errors : ['status' => ['A solicitação não pôde ser gravada.']];
    }
}
