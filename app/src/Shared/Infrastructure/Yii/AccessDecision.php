<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

/**
 * O que a `AccessPolicy` decide para uma requisição a uma rota.
 */
enum AccessDecision
{
    /** A rota é pública ou quem pede está logado: segue para os filtros do controller. */
    case Allow;

    /** Visitante em rota que não está na lista pública: exige login. */
    case RequireLogin;
}
