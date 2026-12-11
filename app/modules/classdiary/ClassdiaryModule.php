<?php

class ClassdiaryModule extends CWebModule
{
    /** @var string Mantido temporariamente enquanto studentClassDiary.php ainda lê a propriedade sem uso. */
    public $baseScriptUrl = '';
    public $baseUrl;

    public function init()
    {
        // this method is called when the module is being created
        // you may place code here to customize the module or the application
        $this->baseUrl = Yii::app()->createUrl('classdiary');

        // import the module-level models and components
        $this->setImport([
            'application.modules.classdiary.ClassdiaryRoutes',
            'classdiary.models.*',
            'classdiary.components.*',
            'classdiary.services.*',
            'classdiary.usecases.*',
        ]);
    }

    public function beforeControllerAction($controller, $action)
    {
        $controller->layout = 'webroot.themes.default.views.layouts.fullmenu';
        return parent::beforeControllerAction($controller, $action);
    }
}
