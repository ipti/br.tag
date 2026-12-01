<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CWebUser;
use IAuthManager;
use LogicException;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Yii;

use function defined;
use function hash;
use function is_array;
use function is_string;

/**
 * Usuário da sessão web do TAG: o `CWebUser` do Yii com a sessão presa ao tenant e o `checkAccess` correto.
 *
 * - **Sessão por tenant.** O prefixo das chaves de estado passa a incluir o tenant (`INSTANCE`, que sai do host).
 *   Com o prefixo padrão do Yii, uma sessão criada num tenant valia em qualquer outro que a recebesse. O tenant
 *   também é gravado como estado no login, e `Controller::init()` derruba a sessão se ele não bater.
 * - **`checkAccess` pelo id numérico.** O `getId()` do `CWebUser` devolve o username, mas `auth_assignment.userid` é o
 *   id numérico, então o `checkAccess` padrão nunca encontrava o papel. Aqui o id vem do `LoginInfo`.
 *
 * `getId()` continua devolvendo o username, porque o `'users' => ['admin']` das `accessRules` compara por ele.
 */
class WebUser extends CWebUser
{
    /** Nome do estado que guarda o tenant onde o login foi feito. */
    public const TENANT_STATE = 'tenant';

    /** Nome do estado que guarda as escolas do usuário (lista de `SchoolRef`). */
    public const SCHOOLS_STATE = 'usersSchools';

    /** @var array<string, bool> */
    private array $accessCache = [];

    /**
     * O prefixo do Yii (ou o definido por `setStateKeyPrefix`) misturado ao tenant.
     */
    public function getStateKeyPrefix()
    {
        // sha256 e não md5: não é segurança (só um nome de chave), mas o SonarCloud barra o md5 em código novo.
        return hash('sha256', parent::getStateKeyPrefix() . '.' . $this->tenantId());
    }

    /**
     * @param bool $fromCookie
     */
    protected function afterLogin($fromCookie): void
    {
        parent::afterLogin($fromCookie);
        $this->accessCache = [];
        $this->setState(self::TENANT_STATE, $this->tenantId());
    }

    protected function afterLogout(): void
    {
        parent::afterLogout();
        $this->accessCache = [];
    }

    /**
     * A sessão foi aberta neste mesmo tenant?
     */
    public function belongsToCurrentTenant(): bool
    {
        return $this->getState(self::TENANT_STATE) === $this->tenantId();
    }

    /**
     * A sessão guarda as escolas no formato antigo (registros do ActiveRecord em vez de `SchoolRef`)?
     *
     * Acontece com quem entrou antes desta versão e continua logado. Esses objetos ficam desatualizados e prendem a
     * sessão às classes do legado, então a sessão não é aproveitada.
     */
    public function hasLegacySchools(): bool
    {
        $schools = $this->getState(self::SCHOOLS_STATE, []);
        if (!is_array($schools)) {
            return true;
        }

        foreach ($schools as $school) {
            if (!$school instanceof SchoolRef) {
                return true;
            }
        }

        return false;
    }

    /**
     * Escolas a que o usuário tem acesso, na ordem em que o login as gravou.
     *
     * @return list<SchoolRef>
     */
    public function schoolRefs(): array
    {
        $schools = $this->getState(self::SCHOOLS_STATE, []);
        $refs = [];
        if (is_array($schools)) {
            foreach ($schools as $school) {
                if ($school instanceof SchoolRef) {
                    $refs[] = $school;
                }
            }
        }

        return $refs;
    }

    /**
     * As escolas do usuário como opções de lista: INEP => nome.
     *
     * @return array<string, string>
     */
    public function schoolOptions(): array
    {
        $options = [];
        foreach ($this->schoolRefs() as $school) {
            $options[$school->inep] = $school->name;
        }

        return $options;
    }

    /**
     * Encerra a sessão que não pode ser aproveitada: a aberta em outro tenant (o estado `tenant` não bate) e a que
     * ainda guarda as escolas no formato antigo. O prefixo das chaves já isola os tenants, então na prática a
     * primeira regra é a segunda trava.
     *
     * @return bool true se a sessão foi encerrada
     */
    public function endForeignSession(): bool
    {
        if ($this->getIsGuest()) {
            return false;
        }

        if ($this->belongsToCurrentTenant() && !$this->hasLegacySchools()) {
            return false;
        }

        $this->logout();

        return true;
    }

    /**
     * @param string       $operation
     * @param array<mixed> $params
     * @param bool         $allowCaching
     */
    public function checkAccess($operation, $params = [], $allowCaching = true)
    {
        if ($this->getIsGuest()) {
            return false;
        }

        $loginInfos = $this->getState('loginInfos');
        if (!$loginInfos instanceof LoginInfo) {
            return false;
        }

        $useCache = $allowCaching && $params === [];
        if ($useCache && isset($this->accessCache[$operation])) {
            return $this->accessCache[$operation];
        }

        $manager = $this->authManager();
        $access = $manager !== null && $manager->checkAccess($operation, $loginInfos->id, $params);

        if ($useCache) {
            $this->accessCache[$operation] = $access;
        }

        return $access;
    }

    /**
     * Tenant desta requisição. Protegido para o teste injetar outro valor.
     */
    protected function tenantId(): string
    {
        // Sem tenant todos compartilhariam o mesmo prefixo: falha fechada em vez de devolver ''.
        if (!defined('INSTANCE') || !is_string(INSTANCE) || INSTANCE === '') {
            throw new LogicException('INSTANCE não está definido: a sessão não pode ser presa a um tenant.');
        }

        return INSTANCE;
    }

    /**
     * RBAC usado pelo `checkAccess`. Protegido para o teste injetar um gerenciador.
     */
    protected function authManager(): ?IAuthManager
    {
        $manager = Yii::app()->getComponent('authManager');

        return $manager instanceof IAuthManager ? $manager : null;
    }
}
