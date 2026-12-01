<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

/**
 * Negar por padrão: toda rota é pública (está em `PublicRoutes`) ou exige login.
 *
 * É pura: recebe a rota e se quem pede é visitante e devolve a decisão. Quem registra, bloqueia ou redireciona é o
 * `Controller::runActionWithFilters()`, conforme o `AccessPolicyMode`. Quem está logado sempre passa: a autorização
 * por papel continua nos filtros de cada controller.
 */
final class AccessPolicy
{
    public function __construct(private readonly PublicRoutes $publicRoutes)
    {
    }

    /**
     * @param string $route    `modulo/controller/action` ou `controller/action`; a caixa não importa
     * @param bool   $isGuest  true quando não há usuário logado
     */
    public function decide(string $route, bool $isGuest): AccessDecision
    {
        if (!$isGuest || $this->publicRoutes->matches($route)) {
            return AccessDecision::Allow;
        }

        return AccessDecision::RequireLogin;
    }
}
