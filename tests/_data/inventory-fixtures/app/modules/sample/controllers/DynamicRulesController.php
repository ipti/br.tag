<?php

class DynamicRulesController extends Controller
{
    public function filters()
    {
        return ['accessControl'];
    }

    public function accessRules()
    {
        $allowed = ['index'];
        return [
            ['allow', 'actions' => $allowed, 'users' => ['@']],
            ['deny', 'users' => ['*']],
        ];
    }

    public function actionIndex()
    {
        echo json_encode(['status' => 'ok']);
    }
}
