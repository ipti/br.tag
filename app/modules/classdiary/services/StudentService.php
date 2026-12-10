<?php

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
        // Fundamental menor
        $classroom = Classroom::model()->findByPk($classroomId);
        $isMinorSchooling = $classroom->checkIsStageMinorEducation();
        if ($isMinorSchooling) {
            $schedules = Schedule::model()->findAll('classroom_fk = :classroom_fk and day = :day and month = :month', [
                'classroom_fk' => $classroomId,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m')
            ]);
            foreach ($schedules as $schedule) {
                $classFault = ClassFaults::model()->find('schedule_fk = :schedule_fk and student_fk = :student_fk', ['schedule_fk' => $schedule->id, 'student_fk' => $studentId]);
                $classFault->justification = $justification == '' ? null : $justification;
                $classFault->save();
            }
        } else {
            $schedule = Schedule::model()->find('classroom_fk = :classroom_fk and day = :day and month = :month and schedule = :schedule', [
                'classroom_fk' => $classroomId,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m'),
                'schedule' => $schedule
            ]);
            $classFault = ClassFaults::model()->find('schedule_fk = :schedule_fk and student_fk = :student_fk', ['schedule_fk' => $schedule->id, 'student_fk' => $studentId]);
            $classFault->justification = $justification == '' ? null : $justification;
            $classFault->save();
        }
    }

    public function getStudent($studentId)
    {
        return StudentIdentification::model()->findByPk($studentId);
    }

    public function getStudentFault($stageFk, $classroomFk, $disciplineFk, $date, $studentFk, $schedule)
    {
        // Fundamental menor
        $classroom = Classroom::model()->findByPk($classroomFk);
        $isMinorSchooling = $classroom->checkIsStageMinorEducation();
        if ($isMinorSchooling) {
            $schedule = Schedule::model()->find('classroom_fk = :classroom_fk and day = :day and month = :month and
            unavailable = 0 group by day order by day, schedule', [
                'classroom_fk' => $classroomFk,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m')
            ]);
        } else {
            $schedule = Schedule::model()->find('classroom_fk = :classroom_fk and day = :day and discipline_fk = :discipline_fk and schedule = :schedule
             and month = :month and unavailable = 0 order by day, schedule', [
                'classroom_fk' => $classroomFk,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'discipline_fk' => $disciplineFk,
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m'),
                'schedule' => $schedule
            ]);
        }
        return ClassFaults::model()->find('schedule_fk = :schedule_fk and student_fk = :student_fk', ['schedule_fk' => $schedule->id, 'student_fk' => $studentFk]);
    }

    public function getStudentDiary($stageFk, $classroomFk, $disciplineFk, $date, $studentFk)
    {
        // Fundamental menor
        $classroom = Classroom::model()->findByPk($classroomFk);
        $isMinorSchooling = $classroom->checkIsStageMinorEducation();
        if ($isMinorSchooling == '1') {
            $schedule = Schedule::model()->find('classroom_fk = :classroom_fk and day = :day and month = :month and unavailable = 0 group by day order by day, schedule', [
                'classroom_fk' => $classroomFk,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m')
            ]);
        } else {
            $schedule = Schedule::model()->find(
                'classroom_fk = :classroom_fk and
            day = :day and
            month = :month and
            discipline_fk = :discipline_fk
            and unavailable = 0
            group by day
            order by day, schedule',
                [
                    'classroom_fk' => $classroomFk,
                    'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                    'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m'),
                    'discipline_fk' => $disciplineFk
                ]
            );
        }
        if (!empty($schedule)) {
            $classDiaryKey = array_search($studentFk, array_column($schedule->classDiaries, 'student_fk'));

            if (is_numeric($classDiaryKey)) {
                return $schedule->classDiaries[$classDiaryKey]->diary;
            } else {
                return '';
            }
        }
    }

    public function saveStudentDiary($stageFk, $classroomFk, $date, $disciplineFk, $studentFk, $studentObservation)
    {
        // Fundamental menor
        $classroom = Classroom::model()->findByPk($classroomFk);
        $isMinorSchooling = $classroom->checkIsStageMinorEducation();
        if ($isMinorSchooling == '1') {
            $schedule = Schedule::model()->find('classroom_fk = :classroom_fk and day = :day and month = :month and unavailable = 0 group by day order by schedule, schedule', [
                'classroom_fk' => $classroomFk,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m')
            ]);
        } else {
            $schedule = Schedule::model()->find('classroom_fk = :classroom_fk and day = :day and month = :month and discipline_fk = :discipline_fk and unavailable = 0 order by schedule, schedule', [
                'classroom_fk' => $classroomFk,
                'day' => DateTime::createFromFormat('d/m/Y', $date)->format('d'),
                'month' => DateTime::createFromFormat('d/m/Y', $date)->format('m'),
                'discipline_fk' => $disciplineFk
            ]);
        }

        if ($studentObservation != '') {
            $classDiary = ClassDiaries::model()->find('schedule_fk = :schedule_fk and student_fk = :student_fk', [':schedule_fk' => $schedule->id, ':student_fk' => $studentFk]);
            if ($classDiary == null) {
                $classDiary = new ClassDiaries();
                $classDiary->schedule_fk = $schedule->id;
                $classDiary->student_fk = $studentFk;
            }
            $classDiary->diary = $studentObservation === '' ? null : $studentObservation;
            if ($classDiary->save()) {
                // Atualização bem-sucedida
            } else {
                // Erro ao atualizar
                $errors = $classDiary->getErrors();
                var_dump($errors);
                exit();
            }
        } else {
            ClassDiaries::model()->deleteAll('schedule_fk = :schedule_fk and student_fk = :student_fk', [':schedule_fk' => $schedule->id, ':student_fk' => $studentFk]);
        }
    }
}
