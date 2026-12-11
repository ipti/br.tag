<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CApplication;
use CApplicationComponent;
use CInlineAction;
use CWebApplication;
use CWebModule;
use RuntimeException;
use stdClass;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

use function array_is_list;
use function date_default_timezone_get;
use function date_default_timezone_set;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_array;
use function is_dir;
use function json_encode;
use function ksort;
use function mkdir;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_USER_NOTICE;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Classe base dos testes de caracterizacao (golden master) do modulo `student` (R4-STUDENT-04 a 09).
 *
 * Responsabilidades:
 * - Estende `IntegrationTestCase` (transacao aberta no `setUp()` e desfeita no `tearDown()`).
 * - Sobe uma `CWebApplication` minima compartilhando a mesma `CDbConnection`, cujo `end()` lanca
 *   uma `RuntimeException` marcada (`END_EXCEPTION_MARKER`) em vez de encerrar o processo PHP.
 * - Fornece `user` falso (`isGuest = true`, `school`, `year`, `loginInfos->id`, flashes em memoria)
 *   e `authManager` falso (`checkAccess` retornando `false` para `reader`) para `TagModel` e `Log`.
 * - Salva e restaura `date_default_timezone_set()`, `$_POST`, `$_GET`, `$_REQUEST` e `$_FILES` no `tearDown()`.
 */
abstract class StudentGoldenMasterTestCase extends IntegrationTestCase
{
    public const string END_EXCEPTION_MARKER = '__TAG_STUDENT_GM_END__';

    private ?CApplication $previousApp = null;
    private string $previousTimezone = 'UTC';

    /** @var array<string, mixed> */
    private array $previousPost = [];

    /** @var array<string, mixed> */
    private array $previousGet = [];

    /** @var array<string, mixed> */
    private array $previousRequest = [];

    /** @var array<string, mixed> */
    private array $previousFiles = [];

    /** @var object|null */
    private ?object $fakeUser = null;

    private ?CWebModule $fakeStudentModule = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousTimezone = date_default_timezone_get();
        $this->previousPost = $_POST;
        $this->previousGet = $_GET;
        $this->previousRequest = $_REQUEST;
        $this->previousFiles = $_FILES;

        date_default_timezone_set('America/Recife');
    }

    protected function tearDown(): void
    {
        try {
            $this->restorePreviousApplication();
            $_POST = $this->previousPost;
            $_GET = $this->previousGet;
            $_REQUEST = $this->previousRequest;
            $_FILES = $this->previousFiles;
            date_default_timezone_set($this->previousTimezone);
        } finally {
            $this->fakeUser = null;
            $this->fakeStudentModule = null;
            parent::tearDown();
        }
    }

    /**
     * Monta a `CWebApplication` minima compartilhando a conexao/transacao ativa do `IntegrationTestCase`.
     */
    protected function mountStudentWebHarness(string $schoolInepId, int $schoolYear, int $userId): void
    {
        $rootDir = dirname(__DIR__, 4);
        $this->previousApp = Yii::app();
        $sharedDb = $this->db();

        /** @var list<string> $imports */
        $imports = require $rootDir . '/app/config/parts/imports.php';

        Yii::setApplication(null);

        $endMarker = self::END_EXCEPTION_MARKER;
        $webApp = new class (
            [
                'basePath' => $rootDir . '/app',
                'name' => 'TAG Student Golden Master Harness',
                'language' => 'pt_br',
                'import' => $imports,
                'components' => [
                    'cache' => ['class' => 'system.caching.CDummyCache'],
                ],
            ],
            $endMarker
        ) extends CWebApplication {
            private string $endMarker;

            /** @param array<string, mixed> $config */
            public function __construct(array $config, string $endMarker)
            {
                $this->endMarker = $endMarker;
                parent::__construct($config);
            }

            /**
             * @param int  $status
             * @param bool $exit
             */
            public function end($status = 0, $exit = true): void
            {
                throw new RuntimeException($this->endMarker, (int) $status);
            }
        };

        $webApp->setComponent('db', $sharedDb);

        $loginInfos = new stdClass();
        $loginInfos->id = $userId;

        $fakeUser = new class ($schoolInepId, $schoolYear, $loginInfos) extends CApplicationComponent {
            public bool $isGuest = true;
            public string $school;
            public int $year;
            public object $loginInfos;

            /** @var array<string, string> */
            private array $flashes = [];

            public function __construct(string $school, int $year, object $loginInfos)
            {
                $this->school = $school;
                $this->year = $year;
                $this->loginInfos = $loginInfos;
            }

            public function setFlash(string $key, mixed $value, mixed $defaultValue = null): void
            {
                $this->flashes[$key] = (string) $value;
            }

            public function hasFlash(string $key): bool
            {
                return isset($this->flashes[$key]);
            }

            public function getFlash(string $key, mixed $defaultValue = null, bool $delete = true): mixed
            {
                $value = $this->flashes[$key] ?? $defaultValue;
                if ($delete) {
                    unset($this->flashes[$key]);
                }

                return $value;
            }

            /** @return array<string, string> */
            public function getAllFlashes(): array
            {
                return $this->flashes;
            }

            public function clearFlashes(): void
            {
                $this->flashes = [];
            }
        };

        $webApp->setComponent('user', $fakeUser);
        $this->fakeUser = $fakeUser;

        $fakeAuthManager = new class () extends CApplicationComponent {
            /** @param array<string, mixed> $params */
            public function checkAccess(string $itemName, mixed $userId, array $params = []): bool
            {
                return false;
            }
        };
        $webApp->setComponent('authManager', $fakeAuthManager);

        $this->fakeStudentModule = new class ('student', null) extends CWebModule {
        };

        Yii::import('application.behaviors.CAfterSaveBehavior', true);
        Yii::import('application.modules.student.models.*');
        Yii::import('application.modules.student.controllers.*');
    }

    protected function createTestableStudentController(string $actionId = 'create'): TestableStudentController
    {
        if ($this->fakeStudentModule === null) {
            throw new RuntimeException('Chame mountStudentWebHarness() antes de createTestableStudentController().');
        }

        $controller = new TestableStudentController('student', $this->fakeStudentModule);
        $controller->setAction(new CInlineAction($controller, $actionId));

        $app = Yii::app();
        if ($app instanceof CWebApplication) {
            $app->setController($controller);
        }

        return $controller;
    }

    /**
     * Executa uma action que pode chamar `redirect()` ou `Yii::app()->end()` sem encerrar o processo PHP.
     * Suprime notices/deprecations legados pre-existentes em `app/**` durante a execucao da action para nao
     * quebrar `failOnNotice`/`failOnDeprecation` do PHPUnit sem alterar codigo de producao.
     */
    protected function runTerminableAction(callable $action): void
    {
        set_error_handler(
            static fn (): bool => true,
            E_NOTICE | E_USER_NOTICE | E_DEPRECATED | E_USER_DEPRECATED
        );

        try {
            $action();
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== self::END_EXCEPTION_MARKER) {
                throw $exception;
            }
        } finally {
            restore_error_handler();
        }
    }

    /** @return array<string, string> */
    protected function getRecordedFlashes(): array
    {
        if ($this->fakeUser === null || !method_exists($this->fakeUser, 'getAllFlashes')) {
            return [];
        }

        /** @var array<string, string> $flashes */
        $flashes = $this->fakeUser->getAllFlashes();

        return $flashes;
    }

    protected function clearRecordedFlashes(): void
    {
        if ($this->fakeUser !== null && method_exists($this->fakeUser, 'clearFlashes')) {
            $this->fakeUser->clearFlashes();
        }
    }

    /**
     * Ordena chaves recursivamente, serializa em JSON estavel e compara com o snapshot versionado.
     *
     * @param array<string, mixed> $actual
     */
    protected function assertMatchesSnapshot(string $snapshotRelativePath, array $actual): void
    {
        $normalized = $this->sortKeysRecursive($actual);
        $actualJson = json_encode(
            $normalized,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";

        $snapshotPath = dirname(__DIR__, 4) . '/' . $snapshotRelativePath;

        if (getenv('GM_UPDATE') === '1') {
            $snapshotDir = dirname($snapshotPath);
            if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true) && !is_dir($snapshotDir)) {
                throw new RuntimeException(sprintf('Nao foi possivel criar o diretorio de snapshot: %s', $snapshotDir));
            }
            file_put_contents($snapshotPath, $actualJson);
        }

        self::assertFileExists(
            $snapshotPath,
            sprintf('Snapshot ausente em %s. Gere com GM_UPDATE=1 apos aprovacao humana.', $snapshotPath)
        );

        $expectedJson = file_get_contents($snapshotPath);
        self::assertIsString($expectedJson);
        self::assertSame(
            $expectedJson,
            $actualJson,
            'Divergencia no golden master de student! Nao regrave o snapshot sem aprovacao humana no card.'
        );
    }

    protected function sortKeysRecursive(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $k => $v) {
            $result[$k] = $this->sortKeysRecursive($v);
        }

        if (!array_is_list($result)) {
            ksort($result);
        }

        return $result;
    }

    private function restorePreviousApplication(): void
    {
        if ($this->previousApp !== null) {
            Yii::setApplication(null);
            Yii::setApplication($this->previousApp);
            $this->previousApp = null;
        }
    }
}
