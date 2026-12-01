<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use function is_string;
use function preg_match;
use function strtoupper;

/**
 * O método HTTP real da requisição, para validar e para registrar em log.
 *
 * O `getRequestType()` do `CHttpRequest` do Yii devolve o `_method` do **corpo** quando ele existe (o truque que deixa um
 * formulário "fingir" PUT ou DELETE). Esse campo é controlado por quem chama: um POST anônimo com `_method` carregando
 * uma quebra de linha forjava linhas no log de segurança, e `_method[]=x` quebrava o `strtoupper` com `TypeError`.
 * Aqui só vale o `REQUEST_METHOD` do servidor, só com letras e em maiúsculas.
 */
final class RequestMethod
{
    /**
     * @param mixed $requestMethod valor de `$_SERVER['REQUEST_METHOD']` (string, ausente ou, num cliente hostil, outra coisa)
     *
     * @return string o método em maiúsculas, ou '' se o valor não for uma palavra de até 10 letras
     */
    public static function fromServer(mixed $requestMethod): string
    {
        if (!is_string($requestMethod) || preg_match('/^[A-Za-z]{1,10}$/D', $requestMethod) !== 1) {
            return '';
        }

        return strtoupper($requestMethod);
    }
}
