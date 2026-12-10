<?php

Yii::import('application.modules.classdiary.services.*');

use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;

/**
 * Fachada de compatibilidade: delega a leitura do aluno ao `FrequencyRepository`.
 *
 * @property GetStudent $GetStudent
 */
class GetStudent
{
    /** @var StudentService|null */
    private $studentService;

    public function __construct($studentService = null)
    {
        $this->studentService = $studentService;
    }

    public function exec($studentId)
    {
        if ($this->studentService !== null) {
            return $this->studentService->getStudent($studentId);
        }

        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new RuntimeException('Container DI nao inicializado.');
        }

        /** @var FrequencyRepository $repository */
        $repository = $container->get(FrequencyRepository::class);
        $name = $repository->findStudentName((int) $studentId);
        if ($name === null) {
            return null;
        }

        return (object) ['id' => (int) $studentId, 'name' => $name];
    }
}
