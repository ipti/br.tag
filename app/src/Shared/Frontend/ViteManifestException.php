<?php

declare(strict_types=1);

namespace Tag\Shared\Frontend;

use RuntimeException;

/**
 * Falha ao ler ou consultar o manifest do Vite (arquivo ausente, JSON inválido ou entrada que não existe).
 *
 * É um erro de montagem do front (falta rodar `composer front:build`, ou o nome da entrada está errado), não um
 * erro do usuário: a mensagem diz o que fazer e deve aparecer para quem desenvolve.
 */
final class ViteManifestException extends RuntimeException
{
}
