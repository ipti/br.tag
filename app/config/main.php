<?php

$LOG_PATH = dirname(__FILE__) . '/../runtime/' . INSTANCE . '/' . date('Y-m-d');

if (!file_exists($LOG_PATH)) {
    mkdir($LOG_PATH, 0777, true);
}

$log_config = [
    'class' => 'CLogRouter',
    'routes' => [
        [
            'class' => 'CFileLogRoute',
            'levels' => 'error,warning,info,trace',
            // exception.*: o CApplication registra toda exceção (inclusive 403/404) com a categoria exception.<Classe>[.<status>]
            'categories' => 'application,system.*,exception.*',
            'logPath' => $LOG_PATH,
            'maxFileSize' => 10240,
            'maxLogFiles' => 5,
            'filter' => [
                'class' => 'CLogFilter',
                'prefixSession' => false,
                'prefixUser' => true,
                'logUser' => false,
                'logVars' => [],
            ],
        ],
        [
            'class' => \Websupport\YiiSentry\LogRoute::class,
            'levels' => 'error,warning',
            // 400/403/404 são respostas esperadas do sistema (rota inexistente, sem permissão): não viram evento
            'except' => ['exception.CHttpException.4*'],
            'enabled' => !YII_DEBUG,
        ],
    ],
];

if (YII_DEBUG) {
    array_push(
        $log_config['routes'],
        [
            'class' => 'CProfileLogRoute',
            'showInFireBug' => true,
            'report' => 'summary',
        ],
    );
}

return [
    'basePath' => dirname(__FILE__) . DIRECTORY_SEPARATOR . '..',
    'name' => 'TAG',
    'theme' => 'default',
    'sourceLanguage' => 'pt-br',
    'language' => 'pt_br',
    'preload' => ['log'],
    'import' => [
        'application.models.*',
        'application.controllers.*',
        'application.components.*',
        'application.components.widgets.*',
        'application.modules.wizard.models.*',
        'application.modules.tag.models.*',
        'application.modules.tag.components.interfaces.*',
        'application.modules.tag.components.adapter.*',
        'application.modules.calendar.models.*',
        'application.modules.curricularmatrix.models.*',
        'application.modules.quiz.models.*',
        'application.modules.sedsp.datasources.sed.*',
        'application.modules.sagres.soap.src.sagresEdu.*',
        'application.components.utils.TagUtils',
        'application.components.utils.TMenu',
        'application.components.utils.TUrlBridge',
        'application.components.utils.AppRoutes',
        'application.components.auth.TFeature',
        'application.components.auth.TTask',
        'application.components.auth.TRole',
        'application.components.utils.TLog',
        'application.components.auth.TNotificationEvent',
        'ext.bncc-import.BNCCImport',
        'ext.imc.IMC',
    ],
    'modules' => [
        // gii escreve código em disco: só entra com debug ligado, GII_ENABLED e GII_PASSWORD definidos, e só
        // aceita localhost. Com password false o gii liberaria sem senha, por isso a senha é exigida aqui.
        ...(defined('TAG_DEBUG') && TAG_DEBUG && getenv('GII_ENABLED') && getenv('GII_PASSWORD') ? [
            'gii' => [
                'class' => 'system.gii.GiiModule',
                'password' => getenv('GII_PASSWORD'),
                'ipFilters' => ['127.0.0.1', '::1'],
                'generatorPaths' => [],
            ],
        ] : []),
        'wizard',
        'school',
        'lunch',
        'resultsmanagement',
        'schoolreport',
        'calendar',
        'timesheet',
        'curricularmatrix',
        'quiz',
        'sagres',
        'tag',
        'professional',
        'sedsp',
        'classdiary',
        'curricularcomponents',
        'stages',
        'foods',
        'dashboard',
        'courseplan',
        'macete',
        'aeerecord',
        'grades',
        'gradeconcept',
        'abilities',
        'enrollmentonline',
        'gestaopresente',
        'systemadmin',
        'inventory',
        'notifications',
        'tools',
        'student',
        'instructor',
        'farmer',
        'gradestructure',
        'classroom',
    ],
    'components' => [
        'utils' => [
            'class' => 'application.components.utils.TagUtils'
        ],
        'notifier' => [
            'class' => 'application.components.NotificationService',
            'defaultExpirationDays' => 30,
        ],
        'features' => [
            'class' => 'application.components.FeaturesComponent'
        ],
        'assetManager' => [
            'forceCopy' => YII_DEBUG
        ],
        'user' => [
            'allowAutoLogin' => true,
            'authTimeout' => 3600
        ],
        'cache' => [
            'class' => 'system.caching.CDbCache'
        ],
        'urlManager' => [
            'urlFormat' => 'get',
            'showScriptName' => false,
            'caseSensitive' => false,
            'rules' => [
                'matriz-curricular/' => 'curricularmatrix/',
                'matriz-curricular/<action:\w+>' => 'curricularmatrix/curricularmatrix/<action>',
                'matriz-curricular/<action:\w+>/<id:\d+>' => 'curricularmatrix/curricularmatrix/<action>',

                'quadro-de-horario/' => 'timesheet/',
                'quadro-de-horario/<action:\w+>' => 'timesheet/timesheet/<action>',
                'quadro-de-horario/<action:\w+>/<id:\d+>' => 'timesheet/timesheet/<action>',

                'calendario/' => 'calendar/',
                'calendario/<action:\w+>' => 'calendar/default/<action>',
                'calendario/<action:\w+>/<id:\d+>' => 'calendar/default/<action>',

                'merenda-escolar/' => 'lunch/',
                'merenda-escolar/estoque/' => 'lunch/stock/',
                'merenda-escolar/estoque/<action:\w+>' => 'lunch/stock/<action>',
                'merenda-escolar/menu' => 'lunch/lunch/',
                'merenda-escolar/menu/<action:\w+>' => 'lunch/lunch/<action>',
                'merenda-escolar/menu/<action:\w+>/<id:\d+>' => 'lunch/lunch/<action>',

                'merenda/' => 'foods/',
                'merenda/cardapio' => 'foods/foodmenu/',
                'merenda/cardapio/<action:\w+>' => 'foods/foodmenu/<action>',

                'boletim-escolar/' => 'schoolreport/default/select',
                'boletim-escolar/notas/<eid:\d+>' => 'schoolreport/default/grades',
                'boletim-escolar/frequencia/<eid:\d+>' => 'schoolreport/default/frequency',
                'boletim-escolar/<action:\w+>' => 'schoolreport/default/<action>',
                'boletim-escolar/<action:\w+>/<eid:\d+>' => 'schoolreport/default/<action>',

                'questionario/' => 'quiz/',
                'questionario/<action:\w+>' => 'quiz/default/<action>',
                'questionario/<action:\w+>/<id:\d+>' => 'quiz/default/<action>',

                '<controller:\w+>/<id:\d+>' => '<controller>/view',
                '<controller:\w+>/<action:\w+>/<id:\d+>' => '<controller>/<action>',
                '<controller:\w+>/<action:\w+>' => '<controller>/<action>',

                'gestao-resultados/' => 'resultsmanagement/',
                'gestao-resultados/escola' => 'resultsmanagement/managementschool/',

                'gestao-resultados/escola/<action:\w+>' => 'resultsmanagement/managementschool/<action>',
                'gestao-resultados/escola/<action:\w+>/<sid:\d+>' => 'resultsmanagement/managementschool/<action>',

                'profissional/<action:\w+>/<id:\d+>' => 'professional/default/<action>',

                'almoxarifado/' => 'inventory/',
                'almoxarifado/itens' => 'inventory/item/',
                'almoxarifado/itens/<action:\w+>' => 'inventory/item/<action>',
                'almoxarifado/itens/<action:\w+>/<id:\d+>' => 'inventory/item/<action>',
                'almoxarifado/movimentacoes' => 'inventory/movement/history',
                'almoxarifado/<action:\w+>' => 'inventory/movement/<action>',

                'notificacoes/' => 'notifications/notifications/index',
                'notificacoes/<action:\w+>' => 'notifications/notifications/<action>',
                'notificacoes/<action:\w+>/<id:\d+>' => 'notifications/notifications/<action>',
                'inbox/' => 'notifications/inbox/index',
                'inbox/<action:\w+>' => 'notifications/inbox/<action>',
                'inbox/<action:\w+>/<id:\d+>' => 'notifications/inbox/<action>',
            ],
        ],
        'db' => unserialize(DBCONFIG),
        'authManager' => [
            'class' => 'CDbAuthManager',
            'connectionID' => 'db',
            'itemTable' => 'auth_item',
            'assignmentTable' => 'auth_assignment',
            'itemChildTable' => 'auth_item_child',
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'sentry' => [
            'class' => \Websupport\YiiSentry\Client::class,
            'dsn' => getenv('SENTRY_DSN'),
            'jsDsn' => getenv('SENTRY_DSN'),
            'options' => [
                'traces_sampler' => function (\Sentry\Tracing\SamplingContext $context): float {
                    Yii::log('Sentry traces_sampler called' . $context->getTransactionContext()->getName(), CLogger::LEVEL_INFO, 'application');
                    return 0.25;
                },
                'traces_sample_rate' => 0.25,
                'profiles_sample_rate' => 0.25,
                'release' => 'tag@' . TAG_VERSION,
                'environment' => INSTANCE,
                'before_send' => function (\Sentry\Event $event): \Sentry\Event {
                    \Sentry\configureScope(
                        function (\Sentry\State\Scope $scope): void {
                        $scope->setUser([
                            'id' => Yii::app()->user->loginInfos->id,
                            'username' => Yii::app()->user->loginInfos->username,
                            'role' => Yii::app()->authManager->getRoles(Yii::app()->user->loginInfos->id)
                        ]);
                    }
                    );
                    return $event;
                }
            ]
        ],
        'log' => $log_config
    ],
    'params' => [
        'adminEmail' => 'webmaster@tag.lo',
    ],
];
