<?php

class DefaultController extends Controller
{
    public function actionIndex()
    {
        $this->render('index');
    }

    public function actionError()
    {
        $this->layout = 'error';
        if ($error = Yii::app()->errorHandler->error) {
            if (Yii::app()->request->isAjaxRequest) {
                // a mensagem de uma CDbException traz o SQL: fora de desenvolvimento só sai o texto seguro
                $safe = SiteController::safeErrorView($error);
                echo $safe['technical']['message'] ?? ($safe['detail'] !== '' ? $safe['detail'] : $safe['title']);
            } else {
                $this->render('error', ['error' => $error]);
            }
        }
    }
}
