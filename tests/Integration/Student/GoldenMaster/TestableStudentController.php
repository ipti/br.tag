<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CModule;
use StudentController;
use Yii;

use function class_exists;
use function dirname;

if (!class_exists(StudentController::class, false)) {
    require_once dirname(__DIR__, 4) . '/app/modules/student/controllers/StudentController.php';
}

/**
 * Subclasse de teste de `StudentController` para os golden masters do modulo `student` (R4-STUDENT-04 a 09).
 *
 * Sobrescreve `redirect()` e `render()` para registrar o desfecho em memoria em vez de enviar
 * cabecalhos HTTP ou renderizar views do tema. Quando `redirect()` recebe `$terminate = true`,
 * chama `Yii::app()->end(0, false)` — que na aplicacao de teste do `StudentGoldenMasterTestCase`
 * lanca uma excecao controlada para interromper a execucao exatamente como em producao.
 */
final class TestableStudentController extends StudentController
{
    /** @var array{url: mixed, statusCode: int}|null */
    public ?array $lastRedirect = null;

    /** @var array{view: string, data: mixed}|null */
    public ?array $lastRender = null;

    public function __construct(string $id = 'student', ?CModule $module = null)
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
