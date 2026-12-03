<?php

class ClassroomModule extends CWebModule
{
    public function init()
    {
        $this->setImport([
            'application.modules.classroom.ClassroomRoutes',
            'classroom.models.*',
            'classroom.components.*',
        ]);
        Yii::import('application.modules.aeerecord.models.*');
    }

    public function beforeControllerAction($controller, $action)
    {
        $controller->layout = 'webroot.themes.default.views.layouts.fullmenu';
        return parent::beforeControllerAction($controller, $action);
    }
}
