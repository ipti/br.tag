<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use IAuthManager;
use Tag\Shared\Infrastructure\Yii\WebUser;

/**
 * WebUser com o tenant e o RBAC injetados, para o teste não depender de `INSTANCE` nem do app web.
 */
final class TenantWebUser extends WebUser
{
    /** Marca que `logout()` foi chamado (o app de console dos testes não tem sessão para destruir). */
    public bool $loggedOut = false;

    public function __construct(private readonly string $tenant, private readonly ?IAuthManager $manager = null)
    {
    }

    public function logout($destroySession = true)
    {
        $this->loggedOut = true;
    }

    /**
     * Dispara o `afterLogin` sem passar pelo `login()`, que regenera o id da sessão (o app de console não tem sessão).
     */
    public function fireAfterLogin(): void
    {
        $this->afterLogin(false);
    }

    /**
     * Dispara o `afterLogout` sem passar pelo `logout()`, que destrói a sessão (o app de console não tem sessão).
     */
    public function fireAfterLogout(): void
    {
        $this->afterLogout();
    }

    protected function tenantId(): string
    {
        return $this->tenant;
    }

    protected function authManager(): ?IAuthManager
    {
        return $this->manager;
    }
}
