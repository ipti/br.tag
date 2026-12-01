<?php

/**
 * Matrícula online: formulário público da prefeitura para o responsável pré-matricular o aluno, sem login.
 * São as actions com `'users' => ['*']` nos dois controllers (EnrollmentonlinestudentidentificationController e
 * EnrollmentonlinepreenrollmenteventonlineController); o formulário público usa o layout próprio do módulo.
 *
 * Fora da lista: `enrollmentonline/default/index` (lista as turmas com a contagem de matrículas, no layout fullmenu do
 * TAG) e `enrollmentonline/enrollmentonlinestudentidentification/renderStudentTable` (as accessRules não a liberam
 * para visitante).
 */
return [
    // Formulário de matrícula online: entrada e gravação. (A regra pública do controller também cita `view`, mas o
    // controller não tem actionView; por isso a rota não está aqui.)
    'enrollmentonline/enrollmentonlinestudentidentification/index',
    'enrollmentonline/enrollmentonlinestudentidentification/create',
    // Selects do formulário (cidades e escolas), chamados por AJAX: o controller trata o 401 em beforeAction e as deixa abertas.
    'enrollmentonline/enrollmentonlinestudentidentification/getCities',
    'enrollmentonline/enrollmentonlinestudentidentification/getSchools',
    // Eventos de pré-matrícula abertos ao público e as etapas de cada evento.
    'enrollmentonline/enrollmentonlinepreenrollmenteventonline/index',
    'enrollmentonline/enrollmentonlinepreenrollmenteventonline/view',
    'enrollmentonline/enrollmentonlinepreenrollmenteventonline/getPreEnrollmentStages',
];
