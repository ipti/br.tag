<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\GetFrequencyInput;
use Tag\ClassDiary\Application\GetFrequencyService;
use Tag\ClassDiary\Application\LegacyFrequencyPresenter;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a consulta de frequencia do dia ao `GetFrequencyService` (`app/src/ClassDiary`).
 *
 * @property GetFrequency $GetFrequency
 */
class GetFrequency
{
    /** @var StudentService|null */
    private $studentService;

    public function __construct($studentService = null)
    {
        $this->studentService = $studentService;
    }

    public function exec($classroomFk, $stageFk, $disciplineFk, $date)
    {
        if ($this->studentService !== null) {
            return $this->studentService->getFrequency($classroomFk, $stageFk, $disciplineFk, $date);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var GetFrequencyService $service */
        $service = $container->get(GetFrequencyService::class);
        /** @var LegacyFrequencyPresenter $presenter */
        $presenter = $container->get(LegacyFrequencyPresenter::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $result = $service->handle(
            GetFrequencyInput::forDay($classroomFk, $date, $disciplineFk),
            $contextFactory->create(),
        );

        return $presenter->toDayArray($result);
    }
}
