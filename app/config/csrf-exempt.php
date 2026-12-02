<?php

/**
 * Rotas isentas da validação de CSRF (`TagHttpRequest`): chamadas que nunca terão o token porque não vêm de um
 * navegador com sessão. Mesmo formato de `app/config/public-routes/*.php` (`modulo/controller/action`, minúsculas, `*`
 * no último segmento). Cada rota diz por que está aqui; o que sai daqui sai por um card.
 *
 * As antigas rotas servidor a servidor do br-nham (`foods/foodrequest/updateAcceptedFoods` e `updateReceivedFoods`)
 * migraram para a API v1 com JWT (R3-API-05) e foram desligadas no R3-API-06.
 */
return [];
