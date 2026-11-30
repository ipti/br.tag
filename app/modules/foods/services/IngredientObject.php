<?php

/**
 * Classe that represents an ingredient from a component to be loaded in JSON response
 */
class IngredientObject
{
    public $foodIdFk;
    public $foodName;
    public $amount;
    public $foodMeasureUnitId;
    public $lip;
    public $pt;
    public $cho;
    public $kcal;
    public $nameFood;
    public $measurementUnit;
    public $measurementForUnit;
    public $amountForUnit;

    public function __construct($model, $foodModel)
    {
        $this->foodIdFk = $model->food_id_fk;
        $this->foodName = $foodModel->description;
        $this->amount = $model->amount;
        $this->foodMeasureUnitId = $model->food_measurement_fk;
        $this->lip = is_numeric($foodModel->lipidius_g) ? round($foodModel->lipidius_g, 2) : $foodModel->lipidius_g;
        $this->pt = is_numeric($foodModel->protein_g) ? round($foodModel->protein_g, 2) : $foodModel->protein_g;
        $this->cho = is_numeric($foodModel->carbohydrate_g) ?
             round($foodModel->carbohydrate_g, 2) : $foodModel->carbohydrate_g;
        $this->kcal = is_numeric($foodModel->energy_kcal) ? round($foodModel->energy_kcal, 2) : $foodModel->energy_kcal;
        $this->nameFood = $foodModel->description;
        $this->measurementUnit = $foodModel->measurementUnit;
        $this->measurementForUnit = $model->measurement_for_unit;
        $this->amountForUnit = $model->amount_for_unit;
    }
}
