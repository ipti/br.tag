<?php

declare(strict_types=1);

namespace Tag\Shared\Exception;

/**
 * O usuário não pode executar a operação (sem login, sem papel ou fora da escola). HTTP 403.
 */
final class AccessDeniedException extends TagException
{
}
