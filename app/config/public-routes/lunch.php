<?php

/**
 * Módulo lunch: `LunchModule` define `lunch/default/error` como errorAction, então o Yii executa essa rota para
 * qualquer erro dentro do módulo, inclusive de visitante (404, 403). Sem estar na lista, o erro viraria redirecionamento.
 */
return [
    // errorAction do módulo (LunchModule): o Yii executa esta rota para qualquer erro dentro do módulo.
    'lunch/default/error',
];
