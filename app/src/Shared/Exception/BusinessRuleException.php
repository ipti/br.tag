<?php

declare(strict_types=1);

namespace Tag\Shared\Exception;

/**
 * Uma regra de negócio impede a operação (por exemplo, fechar uma turma que ainda tem notas abertas). HTTP 422.
 */
final class BusinessRuleException extends TagException
{
}
