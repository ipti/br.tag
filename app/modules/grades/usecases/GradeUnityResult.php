<?php

/**
 * @property string $unityName
 * @property GradeByModalityResult[] $grades
 * @property string|null $unityMedia
 */
class GradeUnityResult
{
    private $unityName;
    private $grades;
    private $unityMedia;
    private $calculationName;

    public function __construct($unityName = null, $calculationName = null)
    {
        $this->unityName = $unityName;
        $this->calculationName = $calculationName;
    }

    public function setUnityMedia($unityMedia)
    {
        $this->unityMedia = $unityMedia;
    }

    public function addGrade(GradeByModalityResult $grade)
    {
        $this->grades[] = $grade;
    }

    public function toArray(): array
    {
        return [
            'unityName' => $this->unityName,
            'calculationName' => $this->calculationName,
            'grades' => array_map(function (GradeByModalityResult $grade) {
                return $grade->toArray();
            }, $this->grades),
            'unityMedia' => $this->unityMedia
        ];
    }
}
