<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\ListDiaryClassroomsService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a listagem de disciplinas do professor ao `ListDiaryClassroomsService`.
 *
 * @property GetDisciplines $GetDisciplines
 */
class GetDisciplines
{
    /** @var InstructorService|null */
    private $instructorService;

    public function __construct($instructorService = null)
    {
        $this->instructorService = $instructorService;
    }

    public function exec()
    {
        if ($this->instructorService !== null) {
            return $this->instructorService->getDisciplines();
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var ListDiaryClassroomsService $service */
        $service = $container->get(ListDiaryClassroomsService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        return $service->listInstructorDisciplines($contextFactory->create());
    }
}
