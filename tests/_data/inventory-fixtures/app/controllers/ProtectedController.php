<?php

class ProtectedController extends Controller
{
    public function actions()
    {
        return [
            'captcha' => ['class' => 'CCaptchaAction'],
        ];
    }

    public function filters()
    {
        return ['accessControl'];
    }

    public function accessRules()
    {
        return [
            [
                'allow',
                'actions' => ['publicPage'],
                'users' => ['*'],
            ],
            [
                'allow',
                'actions' => ['dashboard'],
                'users' => ['@'],
            ],
            [
                'allow',
                'actions' => ['adminOnly'],
                'users' => ['@'],
                'expression' => 'TagUtils::isAdmin()',
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    public function actionPublicPage()
    {
        $this->render('public');
    }

    public function actionDashboard()
    {
        $rows = Yii::app()->db->createCommand('SELECT id FROM school WHERE id = :id')
            ->bindValue(':id', 1)
            ->queryAll();
        echo json_encode($rows);
    }

    public function actionAdminOnly()
    {
        if (TagUtils::isAdmin()) {
            echo CJSON::encode(['ok' => true]);
        }
    }
}
