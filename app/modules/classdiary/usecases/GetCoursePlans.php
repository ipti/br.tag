<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\ListCoursePlansService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a listagem de planos de curso ao `ListCoursePlansService`.
 *
 * @property GetCoursePlans $GetCoursePlans
 */
class GetCoursePlans
{
    /** @var CourseClassService|null */
    private $courseClassService;

    public function __construct($courseClassService = null)
    {
        $this->courseClassService = $courseClassService;
    }

    public function exec($disciplineFk, $stage)
    {
        if ($this->courseClassService !== null) {
            return $this->courseClassService->getCoursePlans($disciplineFk, $stage);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var ListCoursePlansService $service */
        $service = $container->get(ListCoursePlansService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        return $service->handle(
            is_numeric($disciplineFk) ? (int) $disciplineFk : null,
            (int) $stage,
            $contextFactory->create(),
        );
    }
}
