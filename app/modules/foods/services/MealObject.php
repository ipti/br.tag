<?php

/**
 * Classe that represents a meal from a foodMenu to be loaded in JSON response
 */
class MealObject
{
    public $time;
    public $sequence;
    public $turn;
    public $foodMealType;

    public $foodPublicTargetId;
    public $stages = [];
    public $foodPublicTargetName;
    public $foodMealTypeDescription;
    public $mealsComponent = [];

    public function __construct($model, $foodMenuPublicTarget, $mealDescription, $stages)
    {
        $this->time = $model->meal_time;
        $this->sequence = $model->sequence;
        $this->turn = $model->turn;
        $this->foodMealType = $model->food_meal_type_fk;
        $this->foodMealTypeDescription = $mealDescription;
        $this->foodPublicTargetName = $foodMenuPublicTarget->name;
        $this->foodPublicTargetId = $foodMenuPublicTarget->id;
        $this->stages = $stages;
    }

    public function setComponentMeal($modelComponents)
    {
        foreach ($modelComponents as $modelComponent) {
            $modelIngredients = FoodIngredient::model()->findAllByAttributes(['food_menu_meal_componentId' => $modelComponent->id]);
            $component = new MealComponentObject($modelComponent);
            $component->setComponentIngredients($modelIngredients);
            array_push($this->mealsComponent, (array) $component);
        }
    }
}
