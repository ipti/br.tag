<?php

/**
 * Fachada de compatibilidade: todos os fluxos de frequencia, justificativa e diario
 * individual do aluno foram extraidos para `app/src/ClassDiary`.
 */
class StudentService
{
    public function getFrequency($classroomFk, $stageFk, $disciplineFk, $date)
    {
        $facade = new GetFrequency();
        return $facade->exec($classroomFk, $stageFk, $disciplineFk, $date);
    }

    public function getSechedulesToSaveFrequency($schedule, $studentId, $fault, $stageFk, $date, $classroomId)
    {
        $facade = new SaveFrequency();
        $facade->exec($schedule, $studentId, $fault, $stageFk, $date, $classroomId);
    }

    public function saveJustification($studentId, $stageFk, $classroomId, $schedule, $date, $justification)
    {
        $facade = new SaveJustification();
        $facade->exec($studentId, $stageFk, $classroomId, $schedule, $date, $justification);
    }

    public function getStudent($studentId)
    {
        $facade = new GetStudent();
        return $facade->exec($studentId);
    }

    public function getStudentFault($stageFk, $classroomFk, $disciplineFk, $date, $studentFk, $schedule)
    {
        $facade = new GetStudentFault();
        return $facade->exec($stageFk, $classroomFk, $disciplineFk, $date, $studentFk, $schedule);
    }

    public function getStudentDiary($stageFk, $classroomFk, $disciplineFk, $date, $studentFk)
    {
        $facade = new GetStudentDiary();
        return $facade->exec($stageFk, $classroomFk, $disciplineFk, $date, $studentFk);
    }

    public function saveStudentDiary($stageFk, $classroomId, $date, $disciplineFk, $studentId, $studentObservation)
    {
        $facade = new SaveStudentDiary();
        $facade->exec($stageFk, $classroomId, $date, $disciplineFk, $studentId, $studentObservation);
    }
}
