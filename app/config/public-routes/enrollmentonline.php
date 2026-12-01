<?php

/**
 * Matrícula online: formulário público da prefeitura para o responsável pré-matricular o aluno, sem login.
 * São as actions com `'users' => ['*']` nos dois controllers (EnrollmentonlinestudentidentificationController e
 * EnrollmentonlinepreenrollmenteventonlineController); o formulário público (`create`) usa o layout próprio do módulo.
 *
 * Fora da lista: `enrollmentonline/default/index` (lista as turmas com a contagem de matrículas, no layout fullmenu do
 * TAG) e `enrollmentonline/enrollmentonlinestudentidentification/renderStudentTable` (as accessRules não a liberam
 * para visitante).
 */
return [
    // Formulário de matrícula online: gravação. É a tela pública real do módulo.
    'enrollmentonline/enrollmentonlinestudentidentification/create',
    // Selects do formulário (cidades e escolas), chamados por AJAX (resources/functions.js): o controller trata o 401
    // em beforeAction e as deixa abertas.
    'enrollmentonline/enrollmentonlinestudentidentification/getCities',
    'enrollmentonline/enrollmentonlinestudentidentification/getSchools',
    // Etapas de cada evento de pré-matrícula, também chamadas pelo formulário público.
    'enrollmentonline/enrollmentonlinepreenrollmenteventonline/getPreEnrollmentStages',

    // REVISAR: as três abaixo têm `'users' => ['*']` nas accessRules, mas não achei uso anônimo no código.
    // `studentidentification/index($eventId)` lista as solicitações da escola da sessão (`user->school`) no layout
    // fullmenu, que redireciona o visitante; `preenrollmenteventonline/index` lista os eventos (botão "Adicionar evento")
    // e o `beforeAction` do próprio controller redireciona o visitante; `view` é a ficha de um evento. Ficam na lista
    // para o card ser fiel às regras atuais; o log `security.access` mostra se algum visitante chega nelas. Decisão de
    // produto: tirar da lista ou confirmar o uso público (R3-SEC-01).
    'enrollmentonline/enrollmentonlinestudentidentification/index',
    'enrollmentonline/enrollmentonlinepreenrollmenteventonline/index',
    'enrollmentonline/enrollmentonlinepreenrollmenteventonline/view',
];
