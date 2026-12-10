<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\CreateCourseClassInput;
use Tag\ClassDiary\Application\CreateCourseClassService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a criacao de nova aula do plano ao `CreateCourseClassService`.
 *
 * @property ClassesService $classesService
 */
class SaveNewClassContent
{
    /** @var ClassesService|null */
    private $classesService;

    public function __construct($classesService = null)
    {
        $this->classesService = $classesService;
    }

    public function exec($coursePlanId, $content, $methodology, $abilities)
    {
        if ($this->classesService !== null) {
            return $this->classesService->saveNewClassContent($coursePlanId, $content, $methodology, $abilities);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var CreateCourseClassService $service */
        $service = $container->get(CreateCourseClassService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        return $service->handle(
            CreateCourseClassInput::fromRaw($coursePlanId, $content, $methodology, $abilities),
            $contextFactory->create(),
        );
    }
}
