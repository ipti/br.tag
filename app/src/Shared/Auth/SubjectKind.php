<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Tipo de sujeito autenticado em um token da API (`user:<id>` ou `client:<id>`).
 */
enum SubjectKind: string
{
    case User = 'user';
    case Client = 'client';
}
