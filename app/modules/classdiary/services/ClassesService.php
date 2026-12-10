<?php

    class ClassesService
    {
        public function getClassrooms()
        {
            $criteria = new CDbCriteria();
            $criteria->condition = 'school_year = :school_year and school_inep_fk = :school_inep_fk';
            $criteria->order = 'name';
            $criteria->params = $criteria->params = [':school_year' => Yii::app()->user->year, ':school_inep_fk' => Yii::app()->user->school];
            return Classroom::model()->findAll($criteria);
        }

        public function getClassroomsInstructor($discipline)
        {
            if ($discipline != '') {
                $sql = 'SELECT c.id, esvm.id as stage_fk, ii.name as instructor_name, ed.id as edcenso_discipline_fk,
                ed.name as discipline_name, esvm.name as stage_name, c.name
                from instructor_teaching_data itd
                join teaching_matrixes tm ON itd.id = tm.teaching_data_fk
                join instructor_identification ii on itd.instructor_fk = ii.id
                join curricular_matrix cm on tm.curricular_matrix_fk = cm.id
                JOIN edcenso_discipline ed on ed.id = cm.discipline_fk
                join classroom c on c.id = itd.classroom_id_fk
                Join edcenso_stage_vs_modality esvm on esvm.id = c.edcenso_stage_vs_modality_fk
                WHERE ii.users_fk = :users_fk and esvm.id NOT BETWEEN 14 AND 18 and esvm.unified_frequency = :unified_frequency
                and ed.id = :discipline_id and c.school_year = :user_year
                ORDER BY ii.name';

                $command = Yii::app()->db->createCommand($sql);
                $command->bindValue(':users_fk', Yii::app()->user->loginInfos->id, PDO::PARAM_INT)
                ->bindValue(':discipline_id', $discipline, PDO::PARAM_INT)
                ->bindValue(':unified_frequency', 0, PDO::PARAM_INT)
                ->bindValue(':user_year', Yii::app()->user->year, PDO::PARAM_INT);
            } else {
                $sql = 'SELECT c.id, esvm.id as stage_fk, ii.name as instructor_name, ed.id as edcenso_discipline_fk, ed.name as discipline_name, esvm.name as stage_name, c.name
                from instructor_teaching_data itd
                join teaching_matrixes tm ON itd.id = tm.teaching_data_fk
                join instructor_identification ii on itd.instructor_fk = ii.id
                join curricular_matrix cm on tm.curricular_matrix_fk = cm.id
                JOIN edcenso_discipline ed on ed.id = cm.discipline_fk
                join classroom c on c.id = itd.classroom_id_fk
                Join edcenso_stage_vs_modality esvm on esvm.id = c.edcenso_stage_vs_modality_fk
                WHERE ii.users_fk = :users_fk and esvm.id NOT BETWEEN 14 AND 18 and c.school_year = :user_year and esvm.unified_frequency = :unified_frequency
                ORDER BY ii.name';

                $command = Yii::app()->db->createCommand($sql);
                $command->bindValue(':users_fk', Yii::app()->user->loginInfos->id, PDO::PARAM_INT)
                ->bindValue(':unified_frequency', 0, PDO::PARAM_INT)
                ->bindValue(':user_year', Yii::app()->user->year, PDO::PARAM_INT);
            }

            $classrooms = $command->queryAll();
            $minorSchoolingClassroom = $this->getMinorSchoolingClassrooms();

            return [
                'valid' => true,
                'classrooms' => $classrooms,
                'minorSchoolingClassroom' => $minorSchoolingClassroom
            ] ;
        }

        public function getMinorSchoolingClassrooms()
        {
            $sql = 'SELECT c.id, esvm.name as stage_name, c.name, c.edcenso_stage_vs_modality_fk as stage_fk
            from classroom c
            join instructor_teaching_data on instructor_teaching_data.classroom_id_fk = c.id
            join instructor_identification on instructor_teaching_data.instructor_fk = instructor_identification.id
            join edcenso_stage_vs_modality esvm on esvm.id = c.edcenso_stage_vs_modality_fk
            where c.school_year = :school_year and instructor_identification.users_fk = :users_fk and( esvm.id BETWEEN 14 AND 18 or esvm.unified_frequency = :unified_frequency) ';
            $command = Yii::app()->db->createCommand($sql);
            $command->bindValue(':school_year', Yii::app()->user->year, PDO::PARAM_INT)
             ->bindValue(':unified_frequency', 1, PDO::PARAM_INT)
             ->bindValue(':users_fk', Yii::app()->user->loginInfos->id, PDO::PARAM_INT);
            return $command->queryAll();
        }

        /**
         * Summary of getClassContents
         * @param mixed $classroomFk
         * @param mixed $date
         * @param mixed $disciplineFk
         * @return array
         */
        public function getClassContents($classroomFk, $stageFk, $date, $disciplineFk)
        {
            $facade = new GetClassContents();
            return $facade->exec($classroomFk, $stageFk, $date, $disciplineFk);
        }

        /**
         * Summary of SaveClassContents
         * @param mixed $classContent
         * @param mixed $stageFk
         * @param mixed $date
         * @param mixed $disciplineFk
         * @param mixed $classroomFk
         * @return void
         */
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
