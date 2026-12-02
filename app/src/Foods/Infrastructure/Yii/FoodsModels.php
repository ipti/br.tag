<?php

declare(strict_types=1);

namespace Tag\Foods\Infrastructure\Yii;

use Yii;

/**
 * Registra no autoload do Yii os models do foods que os repositórios usam.
 *
 * Esses models só eram importados quando o `FoodsModule` inicia, então nada fora de uma requisição do módulo (a API
 * do R3-API-05, o console, os testes) os enxergava. Importar `foods.models.*` no `app/config/parts/imports.php`
 * não serve: `FoodMenu` e `FoodIngredient` existem também em `app/models/`, e o import em lote trocaria qual dos
 * dois vence no sistema inteiro. Por isso cada classe é importada pelo nome, só as que os repositórios precisam.
 */
final class FoodsModels
{
    private const array CLASSES = [
        'Food',
        'FarmerRegister',
        'FoodRequest',
        'FoodRequestItem',
        'FoodRequestItemAccepted',
        'FoodRequestItemReceived',
        'FoodRequestVsSchoolIdentification',
    ];

    public static function load(): void
    {
        foreach (self::CLASSES as $class) {
            // Sem `forceInclude`: só registra o caminho; o PHP carrega o arquivo no primeiro uso. Repetir é barato.
            Yii::import('application.modules.foods.models.' . $class);
        }
    }
}
