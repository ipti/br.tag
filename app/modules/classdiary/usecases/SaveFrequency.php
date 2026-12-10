<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\SaveFrequencyInput;
use Tag\ClassDiary\Application\SaveFrequencyService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega o salvamento de frequencia ao `SaveFrequencyService` (`app/src/ClassDiary`).
 *
 * @property SaveFrequency $SaveFrequency
 */
class SaveFrequency
{
    /** @var StudentService|null */
    private $studentService;

    public function __construct($studentService = null)
    {
        $this->studentService = $studentService;
    }

    public function exec($schedule, $studentId, $fault, $stageFk, $date, $classroomId)
    {
        if ($this->studentService !== null) {
            return $this->studentService->getSechedulesToSaveFrequency($schedule, $studentId, $fault, $stageFk, $date, $classroomId);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var SaveFrequencyService $service */
        $service = $container->get(SaveFrequencyService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $service->handle(
            SaveFrequencyInput::fromDiaryRequest([
                'classroom_id' => $classroomId,
                'stageFk' => $stageFk,
                'date' => $date,
                'schedule' => $schedule,
                'studentId' => $studentId,
                'fault' => $fault,
            ]),
            $contextFactory->create(),
        );
    }
}
