<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\SaveJustificationInput;
use Tag\ClassDiary\Application\SaveJustificationService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a gravacao de justificativa ao `SaveJustificationService`.
 *
 * @property SaveJustification $SaveJustification
 */
class SaveJustification
{
    /** @var StudentService|null */
    private $studentService;

    public function __construct($studentService = null)
    {
        $this->studentService = $studentService;
    }

    public function exec($studentId, $stageFk, $classroomId, $schedule, $date, $justification)
    {
        if ($this->studentService !== null) {
            return $this->studentService->saveJustification($studentId, $stageFk, $classroomId, $schedule, $date, $justification);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var SaveJustificationService $service */
        $service = $container->get(SaveJustificationService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $service->handle(
            SaveJustificationInput::fromDiaryRequest([
                'studentId' => $studentId,
                'stageFk' => $stageFk,
                'classroomId' => $classroomId,
                'schedule' => $schedule,
                'date' => $date,
                'justification' => $justification,
            ]),
            $contextFactory->create(),
        );
    }
}
