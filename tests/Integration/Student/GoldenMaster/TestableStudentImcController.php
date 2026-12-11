<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CModule;
use StudentIMCController;

use function class_exists;
use function dirname;

if (!class_exists(StudentIMCController::class, false)) {
    require_once dirname(__DIR__, 4) . '/app/modules/student/controllers/StudentimcController.php';
}

/**
 * Subclasse de teste de `StudentIMCController` para o golden master de saude/IMC (R4-STUDENT-09).
 */
final class TestableStudentImcController extends StudentIMCController
{
    /** @var array{url: mixed, statusCode: int}|null */
    public ?array $lastRedirect = null;

    /** @var array{view: string, data: mixed}|null */
    public ?array $lastRender = null;

    public function __construct(string $id = 'studentimc', ?CModule $module = null)
    {
        parent::__construct($id, $module);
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
        if ($this->lastRedirect !== null) {
            return $return ? '' : null;
        }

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
