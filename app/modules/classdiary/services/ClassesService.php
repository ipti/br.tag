<?php

/**
 * Fachada de compatibilidade: todos os fluxos de turmas e conteudos ministrados
 * foram extraidos para `app/src/ClassDiary`.
 */
class ClassesService
{
    public function getClassrooms()
    {
        $facade = new GetClassrooms();
        return $facade->exec(false, '');
    }

    public function getClassroomsInstructor($discipline)
    {
        $facade = new GetClassrooms();
        return $facade->exec(true, $discipline);
    }

    public function getMinorSchoolingClassrooms()
    {
        $result = $this->getClassroomsInstructor('');
        return $result['minorSchoolingClassroom'];
    }

    public function getClassContents($classroomFk, $stageFk, $date, $disciplineFk)
    {
        $facade = new GetClassContents();
        return $facade->exec($classroomFk, $stageFk, $date, $disciplineFk);
    }

    public function saveClassContents($stageFk, $date, $disciplineFk, $classroomFk, $classContent)
    {
        $facade = new SaveClassContents();
        $facade->exec($stageFk, $date, $disciplineFk, $classroomFk, $classContent);
    }

    public function saveNewClassContent($coursePlanId, $content, $methodology, $abilities)
    {
        $facade = new SaveNewClassContent();
        return $facade->exec($coursePlanId, $content, $methodology, $abilities);
    }

    public function isMinorSchooling($classroom, $stageFk)
    {
        return $classroom->checkIsStageMinorEducation();
    }
}
