<?php

declare(strict_types=1);

namespace Tag\Foods\Infrastructure\Yii;

use FarmerRegister;

/**
 * Repositório Yii do cadastro de agricultores (`farmer_register`).
 *
 * Não é `final` para os testes unitários substituírem por uma versão em memória.
 */
class FarmerRegisterRepository
{
    /**
     * O id do agricultor com esse CPF (comparação exata, como o legado), ou null se não houver.
     */
    public function findIdByCpf(string $cpf): ?int
    {
        FoodsModels::load();
        $record = FarmerRegister::model()->findByAttributes(['cpf' => $cpf]);
        if (!$record instanceof FarmerRegister) {
            return null;
        }

        return ModelValue::int($record->getAttribute('id'));
    }
}
