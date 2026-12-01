<?php

/**
 * Rotas públicas do SiteController (raiz). Cada rota diz por que um visitante precisa dela.
 *
 * Fora da lista, de propósito: `site/contact` e `site/page` (sobra do esqueleto do Yii, nenhuma tela chama) e
 * `site/captcha` (só a página `contact` usa). Se alguém ainda acessa, o log `security.access` mostra.
 */
return [
    // Tela de login.
    'site/login',
    // Encerra a sessão; para um visitante só redireciona.
    'site/logout',
    // errorAction do app (main.php): o Yii executa esta rota para qualquer erro, inclusive de visitante (404, 403).
    'site/error',
    // Rota padrão (`/` sem `?r=`): para o visitante, a action só redireciona para site/login.
    'site/index',
];
