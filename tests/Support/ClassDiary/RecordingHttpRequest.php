<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CHttpException;
use CHttpRequest;

/**
 * Substituto de CHttpRequest para testes de integracao do modulo classdiary (R4-CLASSDIARY-08).
 *
 * Captura chamadas a `$controller->redirect(...)` sem encerrar o processo do PHPUnit,
 * registrando URL e status HTTP e interrompendo a action via CHttpException controlada.
 */
final class RecordingHttpRequest extends CHttpRequest
{
    public ?string $redirectUrl = null;
    public ?int $redirectStatusCode = null;

    public function init(): void
    {
        // Evita dependencias de SAPI/headers no ambiente CLI do PHPUnit.
    }

    public function getRequestUri(): string
    {
        return '/?r=classdiary/default/studentClassDiary';
    }

    public function getScriptUrl(): string
    {
        return '/index.php';
    }

    public function redirect($url, $terminate = true, $statusCode = 302): void
    {
        $this->redirectUrl = (string) $url;
        $this->redirectStatusCode = (int) $statusCode;

        if ($terminate) {
            throw new CHttpException((int) $statusCode, 'Redirect intercepted by RecordingHttpRequest.');
        }
    }

    public function hasRedirect(): bool
    {
        return $this->redirectUrl !== null;
    }

    public function reset(): void
    {
        $this->redirectUrl = null;
        $this->redirectStatusCode = null;
    }
}
