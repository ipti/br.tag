<?php

require __DIR__ . '/R0Sysadmin01Characterization.php';

foreach (['createUser', 'index', 'manageUsers', 'update', 'editPassword', 'PHPConfig', 'changelog'] as $action) {
    if (accessAllowed('guest', $action, 'POST')) throw new RuntimeException('Visitante autorizado em ' . $action);
}
foreach (['instructor', 'manager', 'guardian', 'nutritionist', 'foodServiceWorker'] as $role) {
    foreach (['createUser', 'index', 'manageUsers', 'update', 'deleteUser'] as $action) {
        if (accessAllowed($role, $action, 'POST')) throw new RuntimeException($role . ' autorizado em ' . $action);
    }
    if (!accessAllowed($role, 'editPassword', 'POST')) throw new RuntimeException($role . ' não pode acessar troca de senha');
    // R0-INFRA-02: o banner da página inicial leva ao changelog para todos os perfis logados
    if (!accessAllowed($role, 'changelog')) throw new RuntimeException($role . ' não pode abrir o changelog');
}
if (!accessAllowed('reader', 'index') || !accessAllowed('reader', 'editPassword')) throw new RuntimeException('Exceção do leitor não preservada');
if (!accessAllowed('reader', 'changelog')) throw new RuntimeException('Leitor não pode abrir o changelog');
foreach (['createUser', 'manageUsers', 'update', 'deleteUser'] as $action) {
    if (accessAllowed('reader', $action)) throw new RuntimeException('Leitor autorizado em ' . $action);
}
if (method_exists('DefaultController', 'actionPHPConfig')) throw new RuntimeException('actionPHPConfig ainda existe');
echo "R0-SYSADMIN-01: regras de acesso aprovadas\n";
