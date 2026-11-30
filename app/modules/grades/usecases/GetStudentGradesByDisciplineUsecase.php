<?php

/**
 * @property int $classroomId
 * @property int $disciplineId
 * @property int $unityId
 * @property int $stageId
 * @property int isClassroomStage
 */
class GetStudentGradesByDisciplineUsecase
{
    private $classroomId;
    private $disciplineId;
    private $unityId;
    private $stageId;
    private $isClassroomStage;

    public function __construct(int $classroomId, int $disciplineId, int $unityId, int $stageId, int $isClassroomStage)
    {
        $this->classroomId = $classroomId;
        $this->disciplineId = $disciplineId;
        $this->unityId = $unityId;
        $this->stageId = $stageId;
        $this->isClassroomStage = $isClassroomStage;
    }

    /**
     * Summary of exec
     * @throws \NoActiveStudentsException
     * @return array<StructClassromGradeResult
     */
    public function exec()
    {
        /** @var Classroom $classroom */
        $classroom = Classroom::model()->with('activeStudentEnrollments.studentFk')->findByPk($this->classroomId);

        if ($classroom == null) {
            throw new NoActiveStudentsException();
        }
        $rules = $classroom->getGradeRules($this->stageId);

        $totalEnrollments = $classroom->activeStudentEnrollments;
        $studentEnrollments = [];
        if (TagUtils::isMultiStage($classroom->edcenso_stage_vs_modality_fk) && $this->isClassroomStage == 0) {
            foreach ($totalEnrollments as $enrollment) {
                if ($enrollment->edcenso_stage_vs_modality_fk == $this->stageId) {
                    array_push($studentEnrollments, $enrollment);
                }
            }
        } else {
            $studentEnrollments = $classroom->activeStudentEnrollments;
        }
        $showSemAvarageColumn = $this->checkSemesterUnities($classroom->id, $this->stageId) && $rules->gradeCalculationFk->name == 'Média Semestral';

        $unitiesByDisciplineResult = $this->getGradeUnitiesByDiscipline($rules->id);
        $unitiesByDiscipline = array_filter($unitiesByDisciplineResult, function ($item) {
            return $item['id'] == $this->unityId;
        });
        $unitiesByDiscipline = array_values($unitiesByDiscipline);

        // grade_results.grade_N is written by CalculateNumericGradeUsecase using the
        // index of this same unit within GetGradeUnitiesByDisciplineUsecase's result,
        // which only includes TYPE_UNITY/TYPE_UNITY_BY_CONCEPT/TYPE_UNITY_WITH_RECOVERY
        // (it excludes TYPE_FINAL_RECOVERY). getGradeUnitiesByDiscipline() below returns
        // every unity type with no such filter, so when a TYPE_FINAL_RECOVERY unity sorts
        // before the requested one by id, searchUnityById() returns an index one higher
        // than the write side used — reading the next unit's cached average instead of
        // this one's. Excluding the same types here keeps both indices in sync.
        $unitiesForOrder = array_values(array_filter($unitiesByDisciplineResult, function ($unity) {
            return in_array($unity->type, [
                GradeUnity::TYPE_UNITY,
                GradeUnity::TYPE_UNITY_BY_CONCEPT,
                GradeUnity::TYPE_UNITY_WITH_RECOVERY,
            ], true);
        }));
        $unityOrder = $this->searchUnityById($unitiesForOrder);

        if ($studentEnrollments == []) {
            throw new NoActiveStudentsException();
        }

        $unityColumns = [];

        foreach ($unitiesByDiscipline as $unity) {
            $normalModalities = [];
            $recoveryModalities = [];

            foreach ($unity->gradeUnityModalities as $modality) {
                if ($modality->type === 'R') {
                    $recoveryModalities[] = $modality;
                } else {
                    $normalModalities[] = $modality;
                }
            }

            // Junta: normais primeiro, recuperação no final
            $orderedModalities = array_merge($normalModalities, $recoveryModalities);

            $unityColumns[] = [
                'name' => $unity->name,
                'colspan' => $unity->countGradeUnityModalities + ($unity->type === GradeUnity::TYPE_UNITY_WITH_RECOVERY ? 1 : 0),
                'modalities' => array_column($orderedModalities, 'name'),
                'calculationName' => $unity->gradeCalculationFk->name,
                'recoveryPartialFk' => $unity->parcial_recovery_fk == null ? '' : $unity->parcial_recovery_fk,
                'type' => $unity->type
            ];
        }
        $semester = null;
        $type = null;
        if (count($unitiesByDiscipline) == 1) {
            $semester = $unitiesByDiscipline[0]->semester;
            $type = $unitiesByDiscipline[0]->type;
        }

        $classroomGrades = [];
        foreach ($studentEnrollments as $enrollment) {
            $classroomGrades[] = $this->getStudentGradeByDicipline(
                $enrollment,
                $this->disciplineId,
                $unitiesByDiscipline,
                $unityOrder,
                $type,
                $semester,
                $showSemAvarageColumn
            );
        }
        $partialRecoveryColumns = null;
        $partialRecovery = $this->getpartialRecoveriesByUnity();

        if ($partialRecovery != null) {
            $partialRecoveryColumns = [
                'id' => $partialRecovery->id,
                'name' => $partialRecovery->name,
                'colspan' => 0,
                'modalities' => $partialRecovery->name,
                'calculationName' => $partialRecovery->gradeCalculationFk->name,
            ];
        }
        $result = new StructClassromGradeResult();
        $result->setStudents($classroomGrades)
            ->setIsUnityConcept(false)
            ->setUnityColumns($unityColumns)
            ->setPartialRecoveryColumns($partialRecoveryColumns)
            ->setSemester($semester)
            ->setType($type)
            ->setShowSemAvarageColumn($showSemAvarageColumn);

        if ($rules->rule_type === 'C') {
            $concepts = GradeConcept::model()->findAll();
            $result->setIsUnityConcept(true)
                ->setConcepts(CHtml::listData($concepts, 'id', 'name'));
        }

        return $result->toArray();
    }

    public function checkSemesterUnities($classroomId, $stage)
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'gu';
        $criteria->join = 'join grade_rules gr on gr.id = gu.grade_rules_fk';
        $criteria->join .= ' join grade_rules_vs_edcenso_stage_vs_modality grvesvm on gr.id = grvesvm.grade_rules_fk';
        $criteria->join .= ' join classroom_vs_grade_rules cvgr on cvgr.grade_rules_fk = gr.id';
        $criteria->condition = 'grvesvm.edcenso_stage_vs_modality_fk = :stage and cvgr.classroom_fk = :classroom and type != :type and semester IS NULL';
        $criteria->params = [':classroom' => $classroomId, ':stage' => $stage, ':type' => 'RF'];
        $unities = GradeUnity::model()->findAll($criteria);
        $unitiesTypeUC = count(GradeUnity::model()->findAllByAttributes(['edcenso_stage_vs_modality_fk' => $stage, 'type' => 'UC']));
        $unitiesCount = count($unities);

        return $unitiesCount == 0 && $unitiesTypeUC == 0;
    }

    private function searchUnityById($unities)
    {
        foreach ($unities as $key => $unity) {
            if ($unity->id == $this->unityId) {
                return $key;
            }
        }
        return false;
    }

    /**
     * @return GradeUnity[]
     */
    private function getGradeUnitiesByDiscipline($gradeRulesId)
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'gu';
        $criteria->select = 'distinct gu.id, gu.*';
        $criteria->join = 'join grade_unity_modality gum on gum.grade_unity_fk = gu.id';
        $criteria->condition = 'grade_rules_fk = :grade_rules_fk';
        $criteria->params = [':grade_rules_fk' => $gradeRulesId];
        $criteria->order = 'gu.id';
        return GradeUnity::model()->findAll($criteria);
    }

    /**
     * @return GradePartialRecovery
     */
    private function getpartialRecoveriesByUnity()
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'gpr';
        $criteria->select = 'distinct gpr.id, gpr.*';
        $criteria->join = 'join grade_unity gu on gu.parcial_recovery_fk = gpr.id';
        $criteria->condition = 'gu.id = :unitId';
        $criteria->params = [':unitId' => $this->unityId];
        return GradePartialRecovery::model()->find($criteria);
    }

    public function getSemRecPartial($gradeResult, $semester, $type)
    {
        if ($type == 'RF') {
            if ($gradeResult->sem_avarage_1 === null && $gradeResult->sem_avarage_2 === null) {
                return '';
            } elseif ($gradeResult->sem_avarage_1 !== null && $gradeResult->sem_avarage_2 === null) {
                return $gradeResult->sem_rec_partial_1 < $gradeResult->sem_avarage_1 ? $gradeResult->sem_avarage_1 : $gradeResult->sem_rec_partial_1;
            } elseif ($gradeResult->sem_avarage_1 === null && $gradeResult->sem_avarage_2 !== null) {
                return $gradeResult->sem_rec_partial_2 < $gradeResult->sem_avarage_2 ? $gradeResult->sem_avarage_2 : $gradeResult->sem_rec_partial_2;
            }

            $semRecPartial1 = is_numeric($gradeResult->sem_rec_partial_1) ? $gradeResult->sem_rec_partial_1 : 0;
            $semRecPartial2 = is_numeric($gradeResult->sem_rec_partial_2) ? $gradeResult->sem_rec_partial_2 : 0;

            $gradesSemAvarage1 = max($gradeResult->sem_avarage_1, $semRecPartial1);
            $gradesSemAvarage2 = max($gradeResult->sem_avarage_2, $semRecPartial2);

            return round((($gradesSemAvarage1 + $gradesSemAvarage2) / 2), 1);
        } else {
            if ($semester == 1) {
                return $gradeResult->sem_avarage_1 === null ? '' : $gradeResult->sem_avarage_1;
            } elseif ($semester == 2) {
                return $gradeResult->sem_avarage_2 === null ? '' : $gradeResult->sem_avarage_2;
            }
        }
    }

    /**
     * Get Student grades by discipline
     *
     * @var GradeUnity $unitiesByDiscipline
     *
     * @return StudentGradesResult
     */
    private function getStudentGradeByDicipline(
        $studentEnrollment,
        $discipline,
        $unitiesByDiscipline,
        $unityOrder,
        $type,
        $semester,
        $showSemAvarageColumn
    ) {
        $studentGradeResult = new StudentGradesResult(
            $studentEnrollment->studentFk->name,
            $studentEnrollment->id,
            $studentEnrollment->getCurrentStatus()
        );

        $gradeResult = GradeResults::model()->find(
            'enrollment_fk = :enrollment_fk and discipline_fk = :discipline_fk',
            [
                'enrollment_fk' => $studentEnrollment->id,
                'discipline_fk' => $discipline
            ]
        );

        if ($gradeResult == null) {
            $gradeResult = new GradeResults();
            $gradeResult->enrollment_fk = $studentEnrollment->id;
            $gradeResult->discipline_fk = $discipline;
            $gradeResult->save();
        }

        $semRecPartial = null;
        if ($showSemAvarageColumn) {
            $semRecPartial = $this->getSemRecPartial($gradeResult, $semester, $type);
        } else {
            $semRecPartial = '';
        }

        $finalMedia = $gradeResult->final_media === null || $gradeResult->final_media >= $gradeResult->rec_final ? $gradeResult->final_media : $gradeResult->rec_final;
        $studentGradeResult->setSemAvarage($semRecPartial);
        $studentGradeResult->setFinalMedia($finalMedia);
        $studentGradeResult->setSituation($gradeResult->situation);

        foreach ($unitiesByDiscipline as $unity) {
            /** @var GradeUnity $unit */

            $allGrades = $this->getStudentGradesFromUnity(
                $studentEnrollment->id,
                $discipline
            );

            $gradesByUnity = $this->indexGradesByUnity($allGrades);
            $unityGrades = $gradesByUnity[$unity->id] ?? [];
            $unityResult = new GradeUnityResult($unity->name, $unity->gradeCalculationFk->name);

            if ($unity->type == GradeUnity::TYPE_UNITY || $unity->type == GradeUnity::TYPE_UNITY_WITH_RECOVERY) {
                $unityResult->setUnityMedia($gradeResult['grade_' . ($unityOrder + 1)]);
            } elseif ($unity->type == GradeUnity::TYPE_FINAL_RECOVERY) {
                $unityResult->setUnityMedia($gradeResult['rec_final']);
            } elseif ($unity->type == GradeUnity::TYPE_UNITY_BY_CONCEPT) {
                $unityResult->setUnityMedia($gradeResult['grade_concept_' . ($unityOrder + 1)]);
            }

            // Separa modalidades
            $normalModalities = [];
            $recoveryModalities = [];

            foreach ($unity->gradeUnityModalities as $modality) {
                if ($modality->type === 'R') {
                    $recoveryModalities[] = $modality;
                } else {
                    $normalModalities[] = $modality;
                }
            }

            $orderedModalities = array_merge($normalModalities, $recoveryModalities);

            foreach ($orderedModalities as $modality) {
                if (array_key_exists($modality->id, $unityGrades)) {
                    $grade = $unityGrades[$modality->id];
                } else {
                    $grade = new Grade();
                    $grade->enrollment_fk = $studentEnrollment->id;
                    $grade->discipline_fk = $discipline;
                    $grade->grade_unity_modality_fk = $modality->id;
                    $grade->grade = 0;
                    $grade->validate();
                    $grade->save();
                }

                $gradeByModality = new GradeByModalityResult();
                $gradeByModality->setValue($grade->grade);
                $gradeByModality->setModalityId($modality->id);
                $gradeByModality->setGradeId($grade->id);
                $gradeByModality->setConcept($grade->grade_concept_fk);

                $unityResult->addGrade($gradeByModality);
            }

            $studentGradeResult->addUnity($unityResult);

            if ($unity->parcial_recovery_fk !== null) {
                $gradePartialRecovery = Grade::model()->find(
                    'enrollment_fk = :enrollment_fk and discipline_fk = :discipline_fk and grade_partial_recovery_fk = :grade_partial_recovery_fk',
                    [
                        'enrollment_fk' => $studentEnrollment->id,
                        'discipline_fk' => $discipline,
                        'grade_partial_recovery_fk' => $unity->parcial_recovery_fk
                    ]
                );

                if ($gradePartialRecovery == null) {
                    $gradePartialRecovery = new Grade();
                    $gradePartialRecovery->enrollment_fk = $studentEnrollment->id;
                    $gradePartialRecovery->discipline_fk = $discipline;
                    $gradePartialRecovery->grade = null;
                    $gradePartialRecovery->grade_partial_recovery_fk = $unity->parcial_recovery_fk;
                    $gradePartialRecovery->save();
                }

                $partialRecovery = $unity->parcialRecoveryFk;
                $partialRecoveryResult = new GradePartialRecoveryResult(
                    $partialRecovery->name,
                    $partialRecovery->gradeCalculationFk->name
                );
                $partialRecoveryResult->addGrade($gradePartialRecovery);
                $partialResult = $partialRecovery->gradeCalculationFk->name == 'Média Semestral' ? $gradeResult['sem_rec_partial_' . $partialRecovery->semester] : $gradeResult['rec_partial_' . $partialRecovery->order_partial_recovery];
                $partialRecoveryResult->addRecPartialResult($partialResult);
                $studentGradeResult->addPartialRecovery($partialRecoveryResult);
            }
        }

        return $studentGradeResult;
    }

    /**
     * @return Grade[]
     */
    private function getStudentGradesFromUnity($enrollmentId, $disciplineId): array
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'g';
        $criteria->join = '
        JOIN grade_unity_modality gum ON gum.id = g.grade_unity_modality_fk
        JOIN grade_unity gu ON gu.id = gum.grade_unity_fk';
        $criteria->condition = '
        g.enrollment_fk = :enrollment
        AND g.discipline_fk = :discipline
    ';
        $criteria->params = [
            ':enrollment' => $enrollmentId,
            ':discipline' => $disciplineId,
        ];

        return Grade::model()->findAll($criteria);
    }

    /**
     * @param Grade[] $grades
     */
    private function indexGradesByUnity(array $grades): array
    {
        $indexed = [];

        foreach ($grades as $grade) {
            $unityId = $grade->gradeUnityModalityFk->gradeUnityFk->id;
            $modalityId = $grade->grade_unity_modality_fk;

            $indexed[$unityId][$modalityId] = $grade;
        }

        return $indexed;
    }
}
