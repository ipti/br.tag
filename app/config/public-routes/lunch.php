<?php

/**
 * Módulo lunch: `LunchModule` define `lunch/default/error` como errorAction, então o Yii executa essa rota para
 * qualquer erro dentro do módulo, inclusive de visitante (404, 403). Sem estar na lista, o erro viraria redirecionamento.
 */
return [
    'lunch/default/error',
];
