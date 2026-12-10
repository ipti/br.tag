<?php

/**
 * Fachada de compatibilidade: as consultas de plano de curso e habilidades foram extraidas
 * para `app/src/ClassDiary/Application`.
 */
class CourseClassService
{
    public function getCourseClasses($coursePlanId)
    {
        $facade = new GetCourseClasses();
        return $facade->exec($coursePlanId);
    }

    public function getCoursePlans($disciplineFk, $stageFk)
    {
        $facade = new GetCoursePlans();
        return $facade->exec($disciplineFk, $stageFk);
    }

    public function getAbilities($disciplineFk, $stageFk)
    {
        $facade = new GetAbilities();
        return $facade->exec($disciplineFk, $stageFk);
    }
}
