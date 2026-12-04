<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use Classroom;
use InstructorTeachingData;
use Tag\ClassDiary\Domain\ClassroomAccessFacts;

/**
 * Repositório Yii para fatos de acesso à turma.
 *
 * Devolve só DTOs (nenhum ActiveRecord sai de Infrastructure/Yii). Não é final para os testes unitários
 * substituírem por uma versão em memória.
 */
class ClassroomAccessRepository
{
    /**
     * Busca os fatos da turma: escola, ano e se o usuário leciona nela.
     *
     * Retorna null se a turma não existe.
     */
    public function findFacts(int $classroomId, int $userId): ?ClassroomAccessFacts
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $schoolInep = ModelValue::string($classroom->getAttribute('school_inep_fk'));
        $year = ModelValue::int($classroom->getAttribute('school_year'));

        $userTeachesInClassroom = $this->userTeachesInClassroom($classroomId, $userId);

        return new ClassroomAccessFacts($schoolInep, $year, $userTeachesInClassroom);
    }

    /**
     * Verifica se o usuário leciona na turma via instructor_teaching_data + instructor_identification.
     */
    private function userTeachesInClassroom(int $classroomId, int $userId): bool
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'itd';
        $criteria->join = 'INNER JOIN instructor_identification ii ON ii.id = itd.instructor_fk';
        $criteria->addCondition('itd.classroom_id_fk = :classroomId');
        $criteria->addCondition('ii.users_fk = :userId');
        $criteria->params = [
            ':classroomId' => $classroomId,
            ':userId' => $userId,
        ];

        return InstructorTeachingData::model()->exists($criteria);
    }
}
