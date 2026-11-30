<?php

class GradePartialRecoveryResult
{
    private $partialRecoveryName;
    private $grade;
    private $calculationName;
    private $recPartialResult;

    public function __construct($partialRecoveryName = null, $calculationName = null)
    {
        $this->partialRecoveryName = $partialRecoveryName;
        $this->calculationName = $calculationName;
    }

    public function addGrade($grade)
    {
        $this->grade = $grade;
    }

    public function addRecPartialResult($recPartialResult)
    {
        $this->recPartialResult = $recPartialResult;
    }

    public function toArray(): array
    {
        return [
            'partialRecoveryName' => $this->partialRecoveryName,
            'grade' => $this->grade,
            'recPartialResult' => $this->recPartialResult,
            'calculationName' => $this->calculationName
        ];
    }
}
