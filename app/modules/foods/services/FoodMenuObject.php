<?php

/**
 * Classes that represents a foodMenu which will be manipulated and send as response to client request
 */
class FoodMenuObject
{
    public $id;
    public $week;
    public $description;
    public $observation;
    public $foodPublicTarget;
    public $startDate;
    public $finalDate;
    public $includeSaturday;
    public $sunday = [];
    public $monday = [];
    public $tuesday = [];
    public $wednesday = [];
    public $thursday = [];
    public $friday = [];
    public $saturday = [];

    public function __construct($model = null, $foodPublicTarget = null)
    {
        if ($model !== null && $foodPublicTarget !== null) {
            $this->id = $model->id;
            $this->week = $model->week;
            $this->description = $model->description;
            $this->observation = $model->observation;
            $this->includeSaturday = $model->include_saturday;
            $this->foodPublicTarget = $foodPublicTarget['id'];
        }
    }

    public function setDateFormated($model)
    {
        $startDate = DateTime::createFromFormat('Y-m-d', $model->start_date);
        $finalDate = DateTime::createFromFormat('Y-m-d', $model->final_date);
        $this->startDate = $startDate->format('d/m/Y');
        $this->finalDate = $finalDate->format('d/m/Y');
    }

    public function setDayMeals($day, $modelMeals, $publicTarget, $stages = null)
    {
        foreach ($modelMeals as $modelMeal) {
            if ($modelMeal->$day) {
                $modelComponents = FoodMenuMealComponent::model()->findAllByAttributes(['food_menu_mealId' => $modelMeal->id]);
                $modelMealType = FoodMealType::model()->findByPk($modelMeal->food_meal_type_fk);
                $meal = new MealObject($modelMeal, $publicTarget, $modelMealType->description, $stages);
                $meal->setComponentMeal($modelComponents);
                array_push($this->$day, (array) $meal);
            }
        }
    }
}
