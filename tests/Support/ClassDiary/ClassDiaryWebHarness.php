<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CApplication;
use CAuthItem;
use CDbConnection;
use CPhpAuthManager;
use CWebApplication;
use CWebUser;
use StudentEnrollment;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;

use Yii;

use function array_values;
use function dirname;
use function in_array;

/**
 * Harness web minimo para executar controllers e usecases legados de `app/modules/classdiary`
 * dentro de testes de integracao (PHPUnit), compartilhando a mesma CDbConnection/transacao.
 */
final class ClassDiaryWebHarness
{
    private ?CApplication $previousApp = null;

    /** @var list<string> */
    private array $roles = ['admin'];

    private int $userId;
    private string $username;
    private string $userName;
    private string $schoolInep;
    private int $schoolYear;

    public function __construct(
        private readonly CDbConnection $db,
        string $schoolInep,
        int $schoolYear,
        int $userId,
        string $username = 'qa_classdiary',
        string $userName = 'QA ClassDiary',
    ) {
        $this->schoolInep = $schoolInep;
        $this->schoolYear = $schoolYear;
        $this->userId = $userId;
        $this->username = $username;
        $this->userName = $userName;
    }

    /**
     * @param list<string> $roles papeis RBAC ativos para o usuario de teste (ex.: ['admin'] ou ['instructor'])
     */
    public function mount(array $roles = ['admin']): void
    {
        $this->roles = array_values($roles);
        $this->previousApp = Yii::app();

        $rootDir = dirname(__DIR__, 3);
        Yii::setApplication(null);

        $app = new class ([
            'basePath' => $rootDir . '/app',
            'import' => [
                'application.models.*',
                'application.components.*',
                'application.components.auth.*',
                'application.components.utils.*',
                'application.modules.classdiary.controllers.*',
                'application.modules.classdiary.services.*',
                'application.modules.classdiary.usecases.*',
            ],
            'components' => [
                'container' => [
                    'class' => ContainerComponent::class,
                ],
            ],
        ]) extends CWebApplication {
            public function end($status = 0, $exit = true): void
            {
                // Nao encerra o processo do PHPUnit.
            }
        };

        $app->setComponent('db', $this->db);

        $authManager = new class ($this->userId, $this->roles) extends CPhpAuthManager {
            /** @var list<string> */
            private array $assignedRoles;

            /**
             * @param list<string> $assignedRoles
             */
            public function __construct(
                private readonly int $allowedUserId,
                array $assignedRoles,
            ) {
                $this->assignedRoles = $assignedRoles;
            }

            public function init(): void
            {
            }

            /**
             * @param list<string> $roles
             */
            public function setAssignedRoles(array $roles): void
            {
                $this->assignedRoles = array_values($roles);
            }

            public function checkAccess($itemName, $userId, $params = []): bool
            {
                if ((int) $userId !== $this->allowedUserId) {
                    return false;
                }

                return in_array((string) $itemName, $this->assignedRoles, true);
            }

            /**
             * @return array<string, CAuthItem>
             */
            public function getAuthItems($type = null, $userId = null): array
            {
                if ($userId !== null && (int) $userId !== $this->allowedUserId) {
                    return [];
                }

                if ($type !== null && (int) $type !== CAuthItem::TYPE_ROLE) {
                    return [];
                }

                $items = [];
                foreach ($this->assignedRoles as $role) {
                    $items[$role] = new CAuthItem($this, $role, CAuthItem::TYPE_ROLE);
                }

                return $items;
            }
        };
        $app->setComponent('authManager', $authManager);

        $webUser = new class ($this->schoolInep, $this->schoolYear, $this->userId, $this->username, $this->userName) extends CWebUser {
            public string $school;
            public int $year;
            public LoginInfo $loginInfos;

            public function __construct(
                string $school,
                int $year,
                int $userId,
                string $username,
                string $userName,
            ) {
                $this->school = $school;
                $this->year = $year;
                $this->loginInfos = new LoginInfo($userId, $username, $userName);
            }

            public function init(): void
            {
            }

            public function getIsGuest(): bool
            {
                return false;
            }

            public function getState($key, $defaultValue = null): mixed
            {
                return match ($key) {
                    'loginInfos' => $this->loginInfos,
                    'school' => $this->school,
                    'year' => $this->year,
                    default => $defaultValue,
                };
            }
        };
        $app->setComponent('user', $webUser);

        // Pre-carrega StudentEnrollment suprimindo apenas E_DEPRECATED de compilacao no PHP 8.3
        // (evita que stderr ou o ErrorHandler do PHPUnit quebrem processos isolados sem afetar runtime).
        $previousReporting = error_reporting();
        error_reporting($previousReporting & ~E_DEPRECATED);
        set_error_handler(static fn (int $severity): bool => ($severity & E_DEPRECATED) !== 0);
        try {
            class_exists(StudentEnrollment::class);
        } finally {
            restore_error_handler();
            error_reporting($previousReporting);
        }
    }

    /**
     * Atualiza os papeis RBAC do usuario no harness montado.
     *
     * @param list<string> $roles
     */
    public function setRoles(array $roles): void
    {
        $this->roles = array_values($roles);
        $authManager = Yii::app()->getComponent('authManager');
        if ($authManager !== null && method_exists($authManager, 'setAssignedRoles')) {
            $authManager->setAssignedRoles($this->roles);
        }
    }

    public function tearDown(): void
    {
        if ($this->previousApp !== null) {
            Yii::setApplication(null);
            Yii::setApplication($this->previousApp);
            $this->previousApp = null;
        }
    }
}
