<?php

/**
 * @property string $studentName
 * @property int $enrollmentId
 * @property string $finalMedia
 * @property string $situation
 * @property GradeUnityResult[] $unities
 */
class StudentGradesResult
{
    private $studentName;
    private $enrollmentId;
    private $finalMedia;
    private $semAvarage;
    private $situation;
    private $unities;
    private $partialRecoveries;
    private $enrollmentStatus;

    public function __construct($studentName, $enrollmentId, $enrollmentStatus)
    {
        $this->studentName = $studentName;
        $this->enrollmentId = $enrollmentId;
        $this->enrollmentStatus = $enrollmentStatus;
    }

    public function getStudentName()
    {
        return $this->studentName;
    }

    public function setFinalMedia($finalMedia)
    {
        $this->finalMedia = $finalMedia;
        return $this;
    }

    public function setSemAvarage($gradesSemAvarage)
    {
        $this->semAvarage = $gradesSemAvarage;
        return $this;
    }

    public function setSituation($situation)
    {
        $this->situation = $situation;

        return $this;
    }

    public function getUnities()
    {
        return $this->unities;
    }

    public function addUnity(GradeUnityResult $unity)
    {
        $this->unities[] = $unity;
    }

    public function getpartialRecoveries()
    {
        return $this->partialRecoveries;
    }

    public function addPartialRecovery(GradePartialRecoveryResult $partialRecovery)
    {
        $this->partialRecoveries[] = $partialRecovery;
    }

    public function toArray(): array
    {
        return [
            'studentName' => $this->studentName ?? null,
            'enrollmentId' => $this->enrollmentId ?? null,
            'enrollmentStatus' => $this->enrollmentStatus ?? null,
            'finalMedia' => $this->finalMedia ?? null,
            'semAvarage' => $this->semAvarage ?? 0,
            'situation' => $this->situation ?? null,
            'unities' => is_array($this->unities) ? array_map(function (GradeUnityResult $unity) {
                return $unity->toArray();
            }, $this->unities) : [],
            'partialRecoveries' => is_array($this->partialRecoveries) ? array_map(function (GradePartialRecoveryResult $partialRecovery) {
                return $partialRecovery->toArray();
            }, $this->partialRecoveries) : [],
        ];
    }
}
