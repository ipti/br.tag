<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\SaveClassContentsInput;
use Tag\ClassDiary\Application\SaveClassContentsService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a gravacao de conteudos ministrados ao `SaveClassContentsService`.
 *
 * @property SaveClassContents $SaveClassContents
 */
class SaveClassContents
{
    /** @var ClassesService|null */
    private $classesService;

    public function __construct($classesService = null)
    {
        $this->classesService = $classesService;
    }

    public function exec($stageFk, $date, $disciplineFk, $classroomFk, $classContent)
    {
        if ($this->classesService !== null) {
            $this->classesService->saveClassContents($stageFk, $date, $disciplineFk, $classroomFk, $classContent);
            return;
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var SaveClassContentsService $service */
        $service = $container->get(SaveClassContentsService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $service->handle(
            SaveClassContentsInput::fromDayRequest([
                'stageFk' => $stageFk,
                'date' => $date,
                'disciplineFk' => $disciplineFk,
                'classroomFk' => $classroomFk,
                'classContent' => $classContent,
            ]),
            $contextFactory->create(),
            false,
        );
    }
}
