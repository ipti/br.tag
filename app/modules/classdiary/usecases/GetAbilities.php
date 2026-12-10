<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\ListCourseAbilitiesService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;

/**
 * Fachada de compatibilidade: delega a listagem de habilidades ao `ListCourseAbilitiesService`.
 *
 * @property GetAbilities $GetAbilities
 */
class GetAbilities
{
    /** @var CourseClassService|null */
    private $courseClassService;

    public function __construct($courseClassService = null)
    {
        $this->courseClassService = $courseClassService;
    }

    public function exec($disciplineFk, $stageFk)
    {
        if ($this->courseClassService !== null) {
            return $this->courseClassService->getAbilities($disciplineFk, $stageFk);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var ListCourseAbilitiesService $service */
        $service = $container->get(ListCourseAbilitiesService::class);

        return $service->handle(
            is_numeric($disciplineFk) ? (int) $disciplineFk : null,
            (int) $stageFk,
        );
    }
}
