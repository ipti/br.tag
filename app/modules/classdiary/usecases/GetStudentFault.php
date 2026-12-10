<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Application\GetStudentDiaryInput;
use Tag\ClassDiary\Application\GetStudentDiaryService;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;

/**
 * Fachada de compatibilidade: delega a verificacao de falta do aluno ao `GetStudentDiaryService`.
 *
 * @property GetStudentFault $GetStudentFault
 */
class GetStudentFault
{
    /** @var StudentService|null */
    private $studentService;

    public function __construct($studentService = null)
    {
        $this->studentService = $studentService;
    }

    public function exec($stageFk, $classroomFk, $disciplineFk, $date, $studentFk, $schedule)
    {
        if ($this->studentService !== null) {
            return $this->studentService->getStudentFault($stageFk, $classroomFk, $disciplineFk, $date, $studentFk, $schedule);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var GetStudentDiaryService $service */
        $service = $container->get(GetStudentDiaryService::class);
        /** @var UserContextFactory $contextFactory */
        $contextFactory = $container->get(UserContextFactory::class);

        $result = $service->handle(
            GetStudentDiaryInput::fromDiaryRequest($classroomFk, $studentFk, $date, $disciplineFk, $schedule),
            $contextFactory->create(),
        );

        return $result->hasFault ? true : null;
    }
}
