<?php

/**
 * Rotas isentas da validação de CSRF (`TagHttpRequest`): chamadas que nunca terão o token porque não vêm de um
 * navegador com sessão. Mesmo formato de `app/config/public-routes/*.php` (`modulo/controller/action`, minúsculas, `*`
 * no último segmento). Cada rota diz por que está aqui; o que sai daqui sai por um card.
 */
return [
    // Chamadas servidor a servidor do br-nham (Cloud Function), autenticadas por Bearer (FoodrequestController::requireNhamToken,
    // token em FOODS_API_TOKEN_IN). Saem desta lista quando o R3 migrar os endpoints para a API com JWT (R3-API-05).
    'foods/foodrequest/updateAcceptedFoods',
    'foods/foodrequest/updateReceivedFoods',
];
