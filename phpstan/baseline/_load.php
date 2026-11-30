<?php

/**
 * Carrega todas as baselines do legado (uma por módulo).
 *
 * O `includes` do PHPStan não aceita glob; um arquivo PHP que devolve a lista resolve. Cada card de módulo
 * mexe só na baseline do seu módulo (sem conflito entre agentes), e `reportUnmatchedIgnoredErrors: true`
 * no phpstan.legacy.neon avisa quando uma entrada deixa de ser necessária, para ela ser apagada.
 */

$baselines = glob(__DIR__ . '/*.neon');
sort($baselines);

return ['includes' => $baselines];
