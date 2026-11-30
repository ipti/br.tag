<?php

/**
 * @property int $id
 * @property int $modalityId
 * @property int $concept
 * @property string $value
 */
class GradeByModalityResult
{
    private $id;
    private $modalityId;
    private $concept;
    private $value;

    public function getModalityId(): string
    {
        return $this->modalityId;
    }

    public function setGradeId(int $id)
    {
        $this->id = $id;
    }

    public function getConcept(): string
    {
        return $this->concept;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function setModalityId(string $modalityId): self
    {
        $this->modalityId = $modalityId;
        return $this;
    }

    public function setConcept($concept): self
    {
        $this->concept = $concept;
        return $this;
    }

    public function setValue($value): self
    {
        $this->value = $value;
        return $this;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'modalityId' => $this->modalityId,
            'concept' => $this->concept,
            'value' => $this->value
        ];
    }
}
