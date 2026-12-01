<?php

use Sentry\Tracing\TransactionContext;
/**
 * Controller is the customized base controller class.
 * All controller classes for this application should extend from this base class.
 */

use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\Event;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Infrastructure\Yii\AccessDecision;
use Tag\Shared\Infrastructure\Yii\AccessPolicy;
use Tag\Shared\Infrastructure\Yii\AccessPolicyMode;
use Tag\Shared\Infrastructure\Yii\PublicRoutes;
use Tag\Shared\Infrastructure\Yii\RequestMethod;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;
use Tag\Shared\Infrastructure\Yii\WebUser;

class Controller extends CController
{
    /**
     * @var string the default layout for the controller view. Defaults to '//layouts/fullmenu',
     * the layout with the TAG menu. See 'themes/default/views/layouts/fullmenu.php'.
     */
    public $layout = '//layouts/fullmenu';
    /**
     * @var array context menu items. This property will be assigned to {@link CMenu::items}.
     */
    public $menu = [];
    /**
     * @var array the breadcrumbs of the current page. The value of this property will
     * be assigned to {@link CBreadcrumbs::links}. Please refer to {@link CBreadcrumbs::links}
     * for more details on how to specify this property.
     */
    public $breadcrumbs = [];

    public $features = [];

    /** Negar por padrão (R2-SEC-02): carregada uma vez por request a partir de app/config/public-routes. */
    private static ?AccessPolicy $accessPolicy = null;

    /** O acesso de visitante a rota fora da lista é registrado uma vez por request. */
    private static bool $accessLogged = false;

    public function init()
    {
        parent::init();

        // Sessão aberta em outro tenant: encerra e segue como visitante (AJAX recebe o 401 abaixo; o resto cai no login
        // pelo controle de acesso). O prefixo das chaves já isola os tenants; esta checagem é a segunda trava.
        // Só vale para o WebUser: a ilha schoolreport usa o CWebUser e os dois controllers do enrollmentonline não
        // chamam parent::init().
        $webUser = Yii::app()->user;
        if ($webUser instanceof WebUser) {
            $webUser->endForeignSession();
        }

        if (!Yii::app()->user->isGuest) {
            $authTimeout = Yii::app()->user->getState('authTimeout', SESSION_MAX_LIFETIME);
            Yii::app()->user->authTimeout = $authTimeout;

            Yii::app()->sentry->setUserContext([
                'id' => Yii::app()->user->loginInfos->id,
                'username' => Yii::app()->user->loginInfos->username,
                'role' => Yii::app()->authManager->getRoles(Yii::app()->user->loginInfos->id)
            ]);
        }

        if (Yii::app()->user->isGuest && Yii::app()->request->isAjaxRequest) {
            // Se a sessão expirou e é uma requisição AJAX
            header('HTTP/1.1 401 Unauthorized');
            echo json_encode(['redirect' => Yii::app()->createUrl('site/login')]);
            Yii::app()->end();
        }
    }

    /**
     * Gancho único por onde passa toda action de controller que estende este: nenhum controller de app/ o sobrescreve,
     * e ele roda antes dos filtros de cada um (`accessControl`), que seguem cuidando da autorização por papel.
     *
     * Negar por padrão: a rota é pública (app/config/public-routes) ou exige login. Em ACCESS_POLICY_MODE=log
     * (padrão) só registra `security.access`; em `enforce` o visitante recebe 401 JSON (AJAX) ou vai ao login.
     */
    public function runActionWithFilters($action, $filters)
    {
        $this->applyAccessPolicy($action);

        parent::runActionWithFilters($action, $filters);
    }

    private function applyAccessPolicy(CAction $action): void
    {
        // Quem está logado sempre passa (a AccessPolicy decide o mesmo): evita ler a lista pública do disco em quase
        // toda requisição. A autorização por papel segue nos filtros de cada controller.
        if (!Yii::app()->user->isGuest) {
            return;
        }

        $mode = AccessPolicyMode::fromEnv(getenv('ACCESS_POLICY_MODE'));

        try {
            self::$accessPolicy ??= new AccessPolicy(PublicRoutes::fromDirectory(Yii::app()->getBasePath() . '/config/public-routes'));
        } catch (Throwable $e) {
            // Qualquer falha ao carregar a lista (formato inválido, erro de sintaxe no arquivo...): em log nada pode
            // mudar na resposta; em enforce uma lista quebrada não pode abrir o sistema.
            Yii::log('Lista de rotas públicas inválida: ' . $e->getMessage(), CLogger::LEVEL_ERROR, 'security.access');
            if ($mode === AccessPolicyMode::Enforce) {
                throw $e;
            }

            return;
        }

        // A rota em minúsculas: o urlManager não diferencia caixa (ex.: ?r=Site/Login).
        $route = strtolower($this->getUniqueId() . '/' . $action->getId());
        if (self::$accessPolicy->decide($route, true) === AccessDecision::Allow) {
            return;
        }

        if (!self::$accessLogged) {
            self::$accessLogged = true;
            Yii::log(sprintf(
                'Visitante em rota fora da lista pública: route=%s method=%s ajax=%d mode=%s',
                $route,
                RequestMethod::fromServer($_SERVER['REQUEST_METHOD'] ?? null),
                Yii::app()->request->getIsAjaxRequest() ? 1 : 0,
                $mode->value,
            ), CLogger::LEVEL_WARNING, 'security.access');
        }

        if ($mode !== AccessPolicyMode::Enforce) {
            return;
        }

        if (Yii::app()->request->getIsAjaxRequest()) {
            // Mesma resposta do init() para sessão expirada.
            header('HTTP/1.1 401 Unauthorized');
            echo json_encode(['redirect' => Yii::app()->createUrl('site/login')]);
            Yii::app()->end();
        }

        Yii::app()->user->loginRequired();
    }

    public function beforeAction($action)
    {
        $transaction = SentrySdk::getCurrentHub()->startTransaction(new TransactionContext(
            Yii::app()->controller->id . '/' . $action->id,
        ));

        SentrySdk::getCurrentHub()->setSpan($transaction);

        if (parent::beforeAction($action)) {
            // Verifica o timeout com base na última atividade
            if (isset(Yii::app()->user->authTimeout)) {
                $lastActivity = Yii::app()->user->getState('last_activity');
                $timeout = Yii::app()->user->authTimeout;

                if ($lastActivity !== null && (time() - $lastActivity > $timeout)) {
                    Yii::app()->user->logout();
                    return false;
                }
            }

            if (!Yii::app()->user->isGuest) {
                // $featuresEnabled = array_reduce($this->features, fn ($curry, $item) => $curry && Yii::app()->features->isEnable($item), true);
                // if (!empty($this->features) && !$featuresEnabled) {
                //     throw new CHttpException(403, 'Você não tem permissão para acessar esta funcionalidade.');
                // }
            }

            // Atualiza a última atividade
            Yii::app()->user->setState('last_activity', time());
            return true;
        }
        return false;
    }

    public function afterAction($action)
    {
        $transaction = SentrySdk::getCurrentHub()->getSpan();
        if ($transaction) {
            $transaction->finish();
        }

        return parent::afterAction($action);
    }

    /**
     * Resolve no container uma classe de app/src (service, repositório...) com as dependências já injetadas.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function service(string $class): object
    {
        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new LogicException('O componente "container" não está configurado em app/config/main.php.');
        }

        return $container->get($class);
    }

    /**
     * Quem está executando a ação, para passar aos services. Lança AccessDeniedException se não houver login.
     */
    public function userContext(): UserContext
    {
        return $this->service(UserContextFactory::class)->create();
    }

    /**
     * Responde JSON e encerra a requisição. O status HTTP sai no cabeçalho e no corpo vai o JSON, para a falha
     * não virar um "200 vazio".
     *
     * @param mixed $data qualquer valor serializável por json_encode (array, DTO com propriedades públicas...)
     */
    public function renderJson(mixed $data, int $status = 200): void
    {
        // Codifica antes de enviar qualquer cabeçalho: se falhar (ex.: texto com UTF-8 inválido vindo do banco), a
        // exceção segue para o tratamento de erros normal e a página de erro não sai com Content-Type JSON.
        $json = json_encode($data, JSON_THROW_ON_ERROR);

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
        Yii::app()->end();
    }
}
