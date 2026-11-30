<?php

declare(strict_types=1);

namespace Tag\Shared\Exception;

/**
 * O registro pedido não existe (ou não é visível para o usuário). HTTP 404.
 */
final class NotFoundException extends TagException
{
}
