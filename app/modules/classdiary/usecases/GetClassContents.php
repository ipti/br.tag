<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\GetDayClassContentsInput;
use Tag\ClassDiary\Application\GetDayClassContentsService;
use Tag\ClassDiary\Application\LegacyClassContentsPresenter;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a consulta diaria de conteudos ao `GetDayClassContentsService`.
 *
 * @property GetClassContents $GetClassContent
 */
class GetClassContents
{
    /** @var ClassesService|null */
    private $classService;

    public function __construct($classService = null)
    {
        $this->classService = $classService;
    }

    public function exec($classroomFk, $stageFk, $date, $disciplineFk)
    {
        if ($this->classService !== null) {
            return $this->classService->getClassContents($classroomFk, $stageFk, $date, $disciplineFk);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var GetDayClassContentsService $service */
        $service = $container->get(GetDayClassContentsService::class);
        /** @var LegacyClassContentsPresenter $presenter */
        $presenter = $container->get(LegacyClassContentsPresenter::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $result = $service->handle(
            GetDayClassContentsInput::fromArray($classroomFk, $date, $disciplineFk),
            $contextFactory->create(),
        );

        return $presenter->toDayArray($result);
    }
}
