<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

/**
 * Resultado normalizado da execucao de uma action legada do modulo classdiary.
 *
 * Separa o comportamento visivel (output e outcome) dos diagnosticos internos
 * (avisos PHP e classe de excecao interna) para que os cards SVC possam limpar
 * warnings e trocar Error por excecao de negocio sem alterar o snapshot de comportamento.
 */
final readonly class CapturedAction
{
    public const string OUTCOME_OK = 'ok';
    public const string OUTCOME_INTERNAL_ERROR = 'erro-interno';

    /**
     * @param string       $output         saida capturada via output buffering
     * @param string       $outcome        'ok', 'http-<status>' (CHttpException) ou 'erro-interno'
     * @param list<string> $warnings       mensagens de warning/notice/deprecation normalizadas
     * @param string|null  $exceptionClass classe da excecao interna quando outcome = 'erro-interno'
     */
    public function __construct(
        public string $output,
        public string $outcome,
        public array $warnings,
        public ?string $exceptionClass = null,
    ) {
    }
}
