<?php

/**
 * Configuração da entrada HTTP da API (`api.php`).
 *
 * Parte de `app/config/main.php` sem usar `CMap::mergeArray` (para não mesclar regras do `urlManager` web):
 * - substitui `urlManager` inteiro por formato `path`, `useStrictParsing`, `routeVar` neutro e regras REST;
 * - remove gii, módulos web e `application.controllers.*` dos imports;
 * - remove `session` (sem PHPSESSID) e substitui `request` por `CHttpRequest` sem CSRF nem cookie validation;
 * - aponta `user` para `ApiWebUser` (estados em memória, sem sessão nem PHPSESSID);
 * - protege `sentry.options.before_send` contra `user`/`loginInfos` nulos e remove rotas de log HTML.
 */
$main = require __DIR__ . '/main.php';

$imports = array_values(array_filter(
    require __DIR__ . '/parts/imports.php',
    static function (string $alias): bool {
        return $alias !== 'application.controllers.*';
    }
));

$components = $main['components'];

// API não tem sessão (sem PHPSESSID) nem camada visual web.
unset(
    $components['session'],
    $components['assetManager'],
    $components['clientScript'],
    $components['widgetFactory']
);

// Substitui `TagHttpRequest` (CSRF web em onBeginRequest) por `CHttpRequest` puro, sem CSRF nem cookies.
$components['request'] = [
    'class' => 'CHttpRequest',
    'enableCsrfValidation' => false,
    'enableCookieValidation' => false,
];

// Substitui o componente inteiro (nunca mesclar com as regras web de main.php).
$components['urlManager'] = [
    'urlFormat' => 'path',
    'showScriptName' => false,
    'caseSensitive' => false,
    'useStrictParsing' => true,
    'routeVar' => '__route',
    'rules' => [
        ['api/v1/ping/index', 'pattern' => 'api/v1/ping', 'verb' => 'GET'],
        ['api/v1/oauth/token', 'pattern' => 'api/v1/oauth/token', 'verb' => 'POST'],
        ['api/v1/oauth/methodNotAllowed', 'pattern' => 'api/v1/oauth/token', 'verb' => 'GET, PUT, PATCH, DELETE, HEAD'],
        ['api/v1/auth/login', 'pattern' => 'api/v1/auth/login', 'verb' => 'POST'],
        ['api/v1/auth/refresh', 'pattern' => 'api/v1/auth/refresh', 'verb' => 'POST'],
        ['api/v1/auth/logout', 'pattern' => 'api/v1/auth/logout', 'verb' => 'POST'],
        ['api/v1/auth/context', 'pattern' => 'api/v1/auth/context', 'verb' => 'POST'],
        ['api/v1/auth/methodNotAllowed', 'pattern' => 'api/v1/auth/<action:(login|refresh|logout|context)>', 'verb' => 'GET, PUT, PATCH, DELETE, HEAD'],
        ['api/v1/me/index', 'pattern' => 'api/v1/me', 'verb' => 'GET'],
        ['api/v1/me/classrooms', 'pattern' => 'api/v1/me/classrooms', 'verb' => 'GET'],
        ['api/v1/me/methodNotAllowed', 'pattern' => 'api/v1/me', 'verb' => 'POST, PUT, PATCH, DELETE'],
        ['api/v1/me/methodNotAllowed', 'pattern' => 'api/v1/me/classrooms', 'verb' => 'POST, PUT, PATCH, DELETE'],
        ['api/v1/foodrequests/acceptedItems', 'pattern' => 'api/v1/food-requests/<id:[0-9a-fA-F-]{36}>/accepted-items', 'verb' => 'POST'],
        ['api/v1/foodrequests/receivedItems', 'pattern' => 'api/v1/food-requests/<id:[0-9a-fA-F-]{36}>/received-items', 'verb' => 'POST'],
    ],
];

// Usuário em memória da API (R3-API-02): sem sessão, sem PHPSESSID.
$components['user'] = [
    'class' => \Tag\Shared\Infrastructure\Yii\ApiWebUser::class,
];

// Sem action HTML web de erro: ApiWebApplication formata tudo como application/problem+json.
$components['errorHandler'] = [
    'errorAction' => null,
];

// Garante que nenhuma rota de log HTML (ex.: CProfileLogRoute) seja anexada às respostas JSON da API.
if (isset($components['log']['routes']) && is_array($components['log']['routes'])) {
    $components['log']['routes'] = array_values(array_filter(
        $components['log']['routes'],
        static function (array $route): bool {
            $class = $route['class'] ?? '';
            return $class !== 'CProfileLogRoute' && $class !== 'CWebLogRoute';
        }
    ));
}

// Desliga o Sentry JS (evita instanciar CClientScript/Raven.js em cada chamada da API) e protege before_send.
if (isset($components['sentry']) && is_array($components['sentry'])) {
    $components['sentry']['jsDsn'] = null;
}

if (isset($components['sentry']['options']) && is_array($components['sentry']['options'])) {
    $components['sentry']['options']['before_send'] = static function (\Sentry\Event $event): \Sentry\Event {
        $app = Yii::app();
        $user = $app !== null ? $app->getComponent('user', false) : null;
        if ($user instanceof CWebUser && !$user->getIsGuest()) {
            $loginInfos = $user->getState('loginInfos');
            if ($loginInfos instanceof \Tag\Shared\Auth\LoginInfo) {
                \Sentry\configureScope(
                    static function (\Sentry\State\Scope $scope) use ($app, $loginInfos): void {
                        $authManager = $app->getComponent('authManager', false);
                        $scope->setUser([
                            'id' => $loginInfos->id,
                            'username' => $loginInfos->username,
                            'role' => $authManager instanceof CAuthManager
                                ? $authManager->getRoles($loginInfos->id)
                                : [],
                        ]);
                    }
                );
            }
        }

        return $event;
    };
}

return [
    'basePath' => $main['basePath'],
    'name' => $main['name'],
    'sourceLanguage' => $main['sourceLanguage'],
    'language' => $main['language'],
    'preload' => $main['preload'],
    'import' => $imports,
    'modules' => [
        'api' => [
            'class' => \Tag\Api\ApiModule::class,
            'authenticator' => new \Tag\Shared\Auth\Jwt\JwtApiAuthenticator(
                new \Tag\Shared\Auth\Infrastructure\Yii\YiiPrincipalResolver()
            ),
        ],
    ],
    'components' => $components,
    'params' => $main['params'],
];
