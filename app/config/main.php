<?php

$LOG_PATH = dirname(__FILE__) . '/../runtime/' . INSTANCE . '/' . date('Y-m-d');

if (!file_exists($LOG_PATH)) {
    mkdir($LOG_PATH, 0777, true);
}

// A requisição chegou por HTTPS? Atrás do proxy que termina o TLS o PHP vê HTTP, então o X-Forwarded-Proto também vale.
// Um cliente que mande esse cabeçalho por HTTP só faz o navegador descartar o próprio cookie, sem efeito para outros usuários.
$isHttps = (isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

$log_config = [
    'class' => 'CLogRouter',
    'routes' => [
        [
            'class' => 'CFileLogRoute',
            'levels' => 'error,warning,info,trace',
            // exception.*: o CApplication registra toda exceção (inclusive 403/404) com a categoria exception.<Classe>[.<status>]
            'categories' => 'application,system.*,exception.*,security.*',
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
    'import' => require __DIR__ . '/parts/imports.php',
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
        // Container de injeção de dependência (PHP-DI) para as classes de app/src. Só é criado quando usado.
        'container' => [
            'class' => \Tag\Shared\Infrastructure\Yii\ContainerComponent::class,
            // Compila fora do modo debug. Não use YII_DEBUG: na web ele é sempre falso (o yii.php carrega antes do
            // config.php); TAG_DEBUG é quem reflete a variável de ambiente.
            'compile' => defined('TAG_DEBUG') && !TAG_DEBUG,
            // Uma pasta por versão e commit: um deploy novo nunca reaproveita o container compilado do anterior.
            'cacheKey' => (defined('TAG_VERSION') ? TAG_VERSION : 'dev') . '-' . (defined('TAG_BUILD_COMMIT') ? TAG_BUILD_COMMIT : ''),
        ],
        'assetManager' => [
            'forceCopy' => YII_DEBUG
        ],
        // Um único jQuery por página (R2-FRONT-04). O pacote `jquery` do Yii é o que `registerCoreScript('jquery')` e
        // todos os widgets (CGridView, CActiveForm, CJui*) carregam; aqui ele passa a servir o 1.12.4 versionado no tema
        // (o mesmo código do arquivo do framework) JUNTO com o Migrate 1.4.1, e a tag crua do 1.8.2 sai dos layouts.
        // O Migrate fica dentro do pacote (e não num pacote à parte) de propósito: o layout só roda depois da view, então
        // os scripts dos widgets (bbq, yiigridview) já estariam registrados, e um pacote registrado pelo layout viria
        // DEPOIS deles. Assim o Migrate sempre vem logo depois do jQuery. As "ilhas" (resultsmanagement) não passam
        // por este pacote: usam o arquivo do jQuery sem Migrate direto no layout.
        // O `baseUrl` é relativo ao app (o Yii acrescenta o prefixo). O arquivo sem .min é o que o Migrate usa para
        // escrever os avisos JQMIGRATE no console. Use TAG_DEBUG (e não YII_DEBUG, que na web é sempre falso).
        'clientScript' => [
            'packages' => [
                'jquery' => [
                    'baseUrl' => 'themes/default/js/vendor',
                    'js' => defined('TAG_DEBUG') && TAG_DEBUG
                        ? ['jquery-1.12.4.js', 'jquery-migrate-1.4.1.js']
                        : ['jquery-1.12.4.min.js', 'jquery-migrate-1.4.1.min.js'],
                ],
            ],
        ],
        // Um único jQuery UI por página (R2-FRONT-05). Os layouts carregam a build 1.12.1 versionada em
        // themes/default/js/vendor (sem tooltip; o button entra só por dependência do dialog) e o tema em
        // themes/default/css/vendor. O CJuiDatePicker, por padrão, ainda injetaria o jquery-ui.min.js COMPLETO do Yii
        // (com tooltip e button) no fim da página e o tema base, e sobrescreveria o $.fn.tooltip do Bootstrap. Com
        // `false` ele só inicializa o datepicker. Qualquer CJui* novo usado nas telas precisa entrar aqui pelo mesmo motivo.
        'widgetFactory' => [
            'widgets' => [
                'CJuiDatePicker' => [
                    'scriptFile' => false,
                    'cssFile' => false,
                ],
            ],
        ],
        // Sessão presa ao tenant e checkAccess pelo id numérico (R2-SEC-01).
        'user' => [
            'class' => \Tag\Shared\Infrastructure\Yii\WebUser::class,
            'allowAutoLogin' => true,
            'authTimeout' => 3600
        ],
        // Cookie da sessão: HttpOnly, SameSite=Lax e Secure quando a requisição chegou por HTTPS ($isHttps, no topo).
        'session' => [
            'class' => 'CHttpSession',
            'cookieParams' => [
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => $isHttps,
            ],
        ],
        // CSRF (R2-SEC-03): validação ligada em CSRF_MODE=log (padrão: registra security.csrf e deixa passar) ou enforce
        // (CHttpException 400). O token vai no corpo (formulários do Yii) ou no header X-CSRF-Token (common.js). Rotas
        // isentas em app/config/csrf-exempt.php. O cookie do token não precisa ser lido pelo JS (o token vem do <meta>).
        'request' => [
            'class' => \Tag\Shared\Infrastructure\Yii\TagHttpRequest::class,
            'enableCsrfValidation' => true,
            'csrfCookie' => [
                'httpOnly' => true,
                'sameSite' => 'Lax',
                'secure' => $isHttps,
            ],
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
