<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\SaveStudentObservationInput;
use Tag\ClassDiary\Application\SaveStudentObservationService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a gravacao da observacao individual ao `SaveStudentObservationService`.
 * Preserva o `var_dump($errors); exit();` legado em caso de falha de validacao fora de `app/src`.
 *
 * @property SaveStudentDiary $SaveStudentDiary
 */
class SaveStudentDiary
{
    /** @var StudentService|null */
    private $studentService;

    public function __construct($studentService = null)
    {
        $this->studentService = $studentService;
    }

    public function exec($stageFk, $classroomId, $date, $disciplineFk, $studentId, $studentObservation)
    {
        if ($this->studentService !== null) {
            return $this->studentService->saveStudentDiary($stageFk, $classroomId, $date, $disciplineFk, $studentId, $studentObservation);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var SaveStudentObservationService $service */
        $service = $container->get(SaveStudentObservationService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $result = $service->handle(
            SaveStudentObservationInput::fromDiaryRequest(
                $classroomId,
                $date,
                $disciplineFk,
                $studentId,
                $studentObservation,
            ),
            $contextFactory->create(),
        );

        if (!$result['saved']) {
            var_dump($result['errors']);
            exit();
        }
    }
}
