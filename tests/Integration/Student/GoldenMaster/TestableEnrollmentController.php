<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CModule;
use EnrollmentController;
use Yii;

use function class_exists;
use function dirname;

if (!class_exists(EnrollmentController::class, false)) {
    require_once dirname(__DIR__, 4) . '/app/modules/student/controllers/EnrollmentController.php';
}

/**
 * Subclasse de teste de `EnrollmentController` para o golden master de matricula (R4-STUDENT-06).
 *
 * Sobrescreve `redirect()` e `render()` para registrar o desfecho em memoria em vez de enviar
 * cabecalhos HTTP ou renderizar views do tema.
 */
final class TestableEnrollmentController extends EnrollmentController
{
    /** @var array{url: mixed, statusCode: int}|null */
    public ?array $lastRedirect = null;

    /** @var array{view: string, data: mixed}|null */
    public ?array $lastRender = null;

    public function __construct(string $id = 'enrollment', ?CModule $module = null)
    {
        parent::__construct($id, $module);
    }

    public function resetRecordedOutcome(): void
    {
        $this->lastRedirect = null;
        $this->lastRender = null;
    }

    /**
     * @param mixed $url
     * @param bool  $terminate
     * @param int   $statusCode
     */
    public function redirect($url, $terminate = true, $statusCode = 302): void
    {
        $this->lastRedirect = [
            'url' => $url,
            'statusCode' => (int) $statusCode,
        ];

        if ($terminate) {
            Yii::app()->end(0, false);
        }
    }

    /**
     * @param string $view
     * @param mixed  $data
     * @param bool   $return
     *
     * @return string|null
     */
    public function render($view, $data = null, $return = false)
    {
        $this->lastRender = [
            'view' => (string) $view,
            'data' => $data,
        ];

        if ($return) {
            return '';
        }

        return null;
    }
}
