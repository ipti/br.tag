<?php

declare(strict_types=1);

namespace Tag\Shared\Exception;

use RuntimeException;

/**
 * Base de todas as exceções de negócio do código novo (app/src).
 *
 * A mensagem de uma TagException é escrita para quem usa o sistema e pode ser exibida como está.
 * Qualquer outra exceção é tratada como erro interno e nunca tem a mensagem exposta (ver ExceptionMapper).
 */
abstract class TagException extends RuntimeException
{
}
