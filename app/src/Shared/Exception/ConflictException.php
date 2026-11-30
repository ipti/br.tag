<?php

declare(strict_types=1);

namespace Tag\Shared\Exception;

/**
 * A operação conflita com o estado atual (registro duplicado, alteração concorrente). HTTP 409.
 */
final class ConflictException extends TagException
{
}
