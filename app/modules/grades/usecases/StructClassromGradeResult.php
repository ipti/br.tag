<?php

/**
 * @property StudentGradesResult[] $students
 * @property array $concepts
 * @property array $unityColumns
 * @property array $partialRecoveryColumns
 * @property bool $isUnityConcept
 */
class StructClassromGradeResult
{
    private $students;
    private $concepts;
    private $isUnityConcept;
    private $semester;
    private $showSemAvarageColumn;
    private $type;
    private $unityColumns;
    private $partialRecoveryColumns;

    /**
     * Get the value of students
     */
    public function getStudents()
    {
        return $this->students;
    }

    /**
     * Set the value of students
     *
     * @return  self
     */
    public function setStudents($students)
    {
        $this->students = $students;

        return $this;
    }

    public function setSemester($semester)
    {
        $this->semester = $semester;

        return $this;
    }

    public function setType($type)
    {
        $this->type = $type;

        return $this;
    }

    public function setShowSemAvarageColumn($showSemAvarageColumn)
    {
        $this->showSemAvarageColumn = $showSemAvarageColumn;

        return $this;
    }

    /**
     * Get the value of concepts
     */
    public function getConcepts()
    {
        return $this->concepts;
    }

    /**
     * Set the value of unityColumns
     *
     * @return  self
     */
    public function setUnityColumns($unityColumns)
    {
        $this->unityColumns = $unityColumns;

        return $this;
    }

    /**
     * Get the value of unityColumns
     */
    public function getUnityColumns()
    {
        return $this->unityColumns;
    }

    /**
     * Set the value of partialRecoveryColumns
     *
     * @return  self
     */
    public function setPartialRecoveryColumns($partialRecoveryColumns)
    {
        $this->partialRecoveryColumns = $partialRecoveryColumns;

        return $this;
    }

    /**
     * Get the value of partialRecoveryColumns
     */
    public function getPartialRecoveryColumns()
    {
        return $this->partialRecoveryColumns;
    }

    /**
     * Set the value of concepts
     *
     * @return  self
     */
    public function setConcepts($concepts)
    {
        $this->concepts = $concepts;

        return $this;
    }

    /**
     * Get the value of isUnityConcept
     */
    public function getIsUnityConcept()
    {
        return $this->isUnityConcept;
    }

    /**
     * Set the value of isUnityConcept
     *
     * @return  self
     */
    public function setIsUnityConcept($isUnityConcept)
    {
        $this->isUnityConcept = $isUnityConcept;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'students' => array_map(function (StudentGradesResult $studentGradesResult) {
                return $studentGradesResult->toArray();
            }, $this->students),
            'unityColumns' => $this->unityColumns,
            'concepts' => $this->concepts,
            'isUnityConcept' => $this->isUnityConcept,
            'partialRecoveryColumns' => $this->partialRecoveryColumns,
            'semester' => $this->semester,
            'showSemAvarageColumn' => $this->showSemAvarageColumn,
            'type' => $this->type
        ];
    }
}
