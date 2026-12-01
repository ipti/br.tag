<?php

/**
 * Módulo foods.
 *
 * As duas actions abaixo são chamadas servidor a servidor pelo br-nham, sem sessão, e se autenticam por Bearer
 * (FoodrequestController::requireNhamToken, com o token em FOODS_API_TOKEN_IN). Saem desta lista quando o R3 migrar os endpoints
 * para a API com JWT (R3-API-05).
 *
 * REVISAR: `foods/foodnotice/*` e `farmer/default/*` têm `'users' => ['*']` nas accessRules, mas todas as telas usam o
 * layout fullmenu (o FoodsModule e o FarmerModule o definem em beforeControllerAction; ele lê `user->loginInfos`) e as
 * chamadas AJAX de visitante já recebem 401 do Controller::init().
 * Nenhuma tela pública foi encontrada, por isso não estão na lista. O log `security.access` confirma o uso real.
 */
return [
    // Atualiza os itens aceitos do pedido de alimentos.
    'foods/foodrequest/updateAcceptedFoods',
    // Atualiza os itens recebidos do pedido de alimentos.
    'foods/foodrequest/updateReceivedFoods',
];
