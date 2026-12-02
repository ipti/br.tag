<?php

/**
 * Módulo foods.
 *
 * As antigas actions públicas do br-nham (`foods/foodrequest/updateAcceptedFoods` e `updateReceivedFoods`) foram
 * migradas para a API v1 (`/api/v1/food-requests/{id}/accepted-items` e `/received-items`, R3-API-05) e removidas
 * no R3-API-06. Nenhuma rota do módulo permanece pública.
 *
 * REVISAR: `foods/foodnotice/*` e `farmer/default/*` têm `'users' => ['*']` nas accessRules, mas todas as telas usam o
 * layout fullmenu (o FoodsModule e o FarmerModule o definem em beforeControllerAction; ele lê `user->loginInfos`) e as
 * chamadas AJAX de visitante já recebem 401 do Controller::init().
 * Nenhuma tela pública foi encontrada, por isso não estão na lista. O log `security.access` confirma o uso real.
 */
return [];
