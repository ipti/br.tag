<?php

/**
 * Portal dos pais (ilha schoolreport): o login é por CPF do responsável e tem sessão própria. O módulo troca o
 * `user` por um CWebUser da ilha antes do gancho do Controller, então "visitante" aqui é quem ainda não entrou no portal.
 *
 * As demais telas do portal (index, select, grades, frequency, logout) já redirecionam o visitante para o login dentro
 * da própria action, e a política faria o mesmo: não precisam estar na lista.
 */
return [
    // Tela de login do portal.
    'schoolreport/default/login',
    // errorAction da ilha (SchoolreportModule): o Yii executa esta rota para qualquer erro, inclusive de visitante.
    'schoolreport/default/error',
];
