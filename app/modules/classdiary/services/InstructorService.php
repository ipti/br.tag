<?php

/**
 * Fachada de compatibilidade: a listagem de disciplinas do professor foi extraida
 * para `ListDiaryClassroomsService` (`app/src/ClassDiary`).
 */
class InstructorService
{
    public function getDisciplines()
    {
        $facade = new GetDisciplines();
        return $facade->exec();
    }
}
