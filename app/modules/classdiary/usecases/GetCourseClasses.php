<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\GetCourseClassesService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;

/**
 * Fachada de compatibilidade: delega a consulta das aulas do plano ao `GetCourseClassesService`.
 * Devolve os dados sem imprimir diretamente (a impressao fica na action).
 *
 * @property GetCourseClasses $GetCourseClasses
 */
class GetCourseClasses
{
    /** @var CourseClassService|null */
    private $courseClassService;

    public function __construct($courseClassService = null)
    {
        $this->courseClassService = $courseClassService;
    }

    public function exec($courseClassId)
    {
        if ($this->courseClassService !== null) {
            return $this->courseClassService->getCourseClasses($courseClassId);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var GetCourseClassesService $service */
        $service = $container->get(GetCourseClassesService::class);

        return $service->handle((int) $courseClassId);
    }
}
