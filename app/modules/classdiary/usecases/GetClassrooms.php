<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\ListDiaryClassroomsInput;
use Tag\ClassDiary\Application\ListDiaryClassroomsService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a listagem de turmas da tela inicial ao `ListDiaryClassroomsService`.
 *
 * @property GetClassrooms $GetClassrooms
 */
class GetClassrooms
{
    /** @var ClassesService|null */
    private $classService;

    public function __construct($classService = null)
    {
        $this->classService = $classService;
    }

    public function exec($isInstructor, $discipline)
    {
        if ($this->classService !== null) {
            return $isInstructor ? $this->classService->getClassroomsInstructor($discipline) : $this->classService->getClassrooms();
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var ListDiaryClassroomsService $service */
        $service = $container->get(ListDiaryClassroomsService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        return $service->handle(
            ListDiaryClassroomsInput::forHome(is_string($discipline) ? $discipline : null),
            $contextFactory->create(),
        )->toHomeArray();
    }
}
