<?php

/**
 * Classe that represents a Component from a meal to be loaded in JSON response
 */
class MealComponentObject
{
    public $description;
    public $ingredients = [];

    public function __construct($model)
    {
        $this->description = $model->description;
    }

    public function setComponentIngredients($modelIngredients)
    {
        foreach ($modelIngredients as $modelIngredient) {
            $foodModel = Food::model()->findByPk($modelIngredient->food_id_fk);
            $ingredient = new IngredientObject($modelIngredient, $foodModel);
            array_push($this->ingredients, (array) $ingredient);
        }
    }
}
