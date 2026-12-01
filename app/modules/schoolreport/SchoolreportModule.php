<?php

class SchoolreportModule extends CWebModule
{
    public $baseScriptUrl;
    public $baseUrl;

    public function init()
    {
        $this->baseUrl = Yii::app()->createUrl('schoolreport');
        $this->baseScriptUrl = Yii::app()->getAssetManager()->publish(Yii::getPathOfAlias('application.modules.schoolreport.resources'));
        $this->layoutPath = yii::getPathOfAlias('schoolreport.views.layouts');
        $this->layout = 'schoolreport';

        $this->setImport([

            'application.modules.schoolreport.SchoolreportRoutes',
            'schoolreport.models.*',
            'schoolreport.components.*',
            'schoolreport.repositories.*',
        ]);
    }

    public function beforeControllerAction($controller, $action)
    {
        if ($controller->id === 'default') {
            // O user principal agora é um WebUser; a ilha usa um CWebUser. Como as classes diferem, o Yii descarta a
            // instância e cria outra só com esta configuração, que perderia o timeout de inatividade do main.php.
            $authTimeout = Yii::app()->user->authTimeout ?? SESSION_MAX_LIFETIME;

            Yii::app()->setComponents([
                'errorHandler' => [
                    'errorAction' => 'schoolreport/default/error',
                ],
                'user' => [
                    'class' => 'CWebUser',
                    'authTimeout' => $authTimeout,
                    'loginUrl' => Yii::app()->createUrl('schoolreport/default/login'),
                ]
            ]);

            // Com o tenant no prefixo, a sessão da ilha também não vale em outro tenant.
            Yii::app()->user->setStateKeyPrefix('_schoolreport_' . INSTANCE);
        }

        return parent::beforeControllerAction($controller, $action);
    }
}
