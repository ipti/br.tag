<?php

class BrokenRulesController extends Controller
{
    public function accessRules()
    {
        return [
            ['allow', 'actions' => ['index'], 'users' => ['@']],
            ['deny', 'users' => ['*']],
        ];
    }

    public function actionIndex()
    {
        $this->render('index');
    }
}
