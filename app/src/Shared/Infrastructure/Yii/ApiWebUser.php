<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CApplicationComponent;
use IAuthManager;
use LogicException;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Exception\AccessDeniedException;

use function array_key_exists;
use function array_keys;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Usuário em memória da API (`/api/`): herda o contrato do `WebUser` sem tocar em `$_SESSION`,
 * `session_start()` nem cookies.
 *
 * Preenche os estados lidos pelo código legado (`loginInfos`, `school`, `year`, `usersSchools`,
 * `hardfoot`, `__id`, `__name`) a partir das claims validadas do token, permitindo que `TagModel`,
 * `TagUtils::is*`, `SchoolIdentification::search()` e `WebUser::schoolRefs()` funcionem sem sessão.
 */
class ApiWebUser extends WebUser
{
    public $allowAutoLogin = false;

    public $autoUpdateFlash = false;

    /** @var array<string, mixed> */
    private array $states = [];

    private ?Claims $claims = null;

    /** @var array<string, bool> */
    private array $apiAccessCache = [];

    private ?IAuthManager $authManagerOverride = null;

    /**
     * Inicializa o componente sem abrir sessão nem restaurar cookie de login web.
     */
    public function init(): void
    {
        CApplicationComponent::init();
    }

    /**
     * Popula os estados em memória a partir das claims e da identidade resolvida para o request atual.
     *
     * @param list<SchoolRef> $usersSchools escolas autorizadas (contrato `SchoolRef` herdado do `WebUser`)
     * @param bool            $hardfoot     restrição por escola lida em `SchoolIdentification::search()` e
     *                                      `resultsmanagement` (padrão `true` = fail-closed; `false` exige opt-in explícito)
     */
    public function authenticateFromClaims(
        Claims $claims,
        LoginInfo $login,
        array $usersSchools = [],
        bool $hardfoot = true,
    ): void {
        $this->clearStates();

        $this->claims = $claims;
        $this->setState('__id', $login->username);
        $this->setState('__name', $login->username);
        $this->setState('loginInfos', $login);
        $this->setState('school', $claims->school);
        $this->setState('year', $claims->year);
        $this->setState(self::SCHOOLS_STATE, $usersSchools);
        $this->setState('hardfoot', $hardfoot);
    }

    public function claims(): ?Claims
    {
        return $this->claims;
    }

    public function loginInfos(): ?LoginInfo
    {
        $loginInfos = $this->getState('loginInfos');

        return $loginInfos instanceof LoginInfo ? $loginInfos : null;
    }

    public function setAuthManager(?IAuthManager $authManager): void
    {
        $this->authManagerOverride = $authManager;
        $this->apiAccessCache = [];
    }

    /**
     * @param string $key
     * @param mixed  $defaultValue
     */
    public function getState($key, $defaultValue = null): mixed
    {
        return array_key_exists($key, $this->states) ? $this->states[$key] : $defaultValue;
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @param mixed  $defaultValue
     */
    public function setState($key, $value, $defaultValue = null): void
    {
        if ($value === $defaultValue) {
            unset($this->states[$key]);

            return;
        }

        $this->states[$key] = $value;
    }

    /**
     * @param string $key
     */
    public function hasState($key): bool
    {
        return array_key_exists($key, $this->states);
    }

    public function clearStates(): void
    {
        $this->states = [];
        $this->claims = null;
        $this->apiAccessCache = [];
    }

    /**
     * Lê mensagens flash exclusivamente da memória, evitando o `array_keys($_SESSION)` herdado de `CWebUser`.
     *
     * @param bool $delete
     *
     * @return array<string, mixed>
     */
    public function getFlashes($delete = true): array
    {
        $prefix = self::FLASH_KEY_PREFIX;
        $prefixLength = strlen($prefix);
        $flashes = [];

        foreach (array_keys($this->states) as $key) {
            if (!str_starts_with($key, $prefix)) {
                continue;
            }

            $flashes[substr($key, $prefixLength)] = $this->states[$key];
            if ($delete) {
                unset($this->states[$key]);
            }
        }

        if ($delete && $flashes !== []) {
            unset($this->states[self::FLASH_COUNTERS]);
        }

        return $flashes;
    }

    /**
     * @param mixed $identity
     * @param int   $duration
     */
    public function login($identity, $duration = 0): never
    {
        throw new LogicException('ApiWebUser não suporta login baseado em sessão.');
    }

    /**
     * @param bool $destroySession
     */
    public function logout($destroySession = true): never
    {
        throw new LogicException('ApiWebUser não suporta logout baseado em sessão.');
    }

    /**
     * @throws AccessDeniedException mapeada pela `ApiWebApplication` para HTTP 401 `application/problem+json`
     */
    public function loginRequired(): never
    {
        throw new AccessDeniedException('Autenticação obrigatória.', 401);
    }

    public function endForeignSession(): bool
    {
        return false;
    }

    /**
     * @param string       $operation
     * @param array<mixed> $params
     * @param bool         $allowCaching
     */
    public function checkAccess($operation, $params = [], $allowCaching = true): bool
    {
        if ($this->getIsGuest()) {
            return false;
        }

        $loginInfos = $this->loginInfos();
        if ($loginInfos === null) {
            return false;
        }

        $useCache = $allowCaching && $params === [];
        if ($useCache && isset($this->apiAccessCache[$operation])) {
            return $this->apiAccessCache[$operation];
        }

        $manager = $this->authManager();
        $access = $manager !== null && $manager->checkAccess($operation, $loginInfos->id, $params);

        if ($useCache) {
            $this->apiAccessCache[$operation] = $access;
        }

        return $access;
    }

    protected function authManager(): ?IAuthManager
    {
        if ($this->authManagerOverride !== null) {
            return $this->authManagerOverride;
        }

        return parent::authManager();
    }
}
