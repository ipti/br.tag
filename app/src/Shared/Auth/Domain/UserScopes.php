<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Domain;

/**
 * Escopos de sessão de pessoa na API v1 (R4-API-01).
 *
 * Papéis RBAC continuam fora do JWT e são consultados em tempo real no `authManager`.
 */
final class UserScopes
{
    public const string APP_USER = 'app:user';
}
