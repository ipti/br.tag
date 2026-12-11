<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CApplication;
use CApplicationComponent;
use CController;
use CInlineAction;
use CWebApplication;
use CWebModule;
use RuntimeException;
use stdClass;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_dir;
use function json_encode;
use function mkdir;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Base dos golden masters do modulo `classroom` (R4-CLASSROOM-05, reaproveitada pelos cards 06 a 09).
 *
 * Monta e desmonta uma CWebApplication minima que compartilha a `CDbConnection` (e a transacao aberta) do
 * IntegrationTestCase, com controller falso `classroom/default/goldenMaster` (o TLog le modulo e action), a
 * sessao falsa (`user` com `school`, `year`, `loginInfos` e as mensagens de flash gravadas) e a comparacao com o
 * snapshot. Os cards seguintes so precisam abrir a sessao (`openSession`) e chamar `assertMatchesSnapshot`.
 *
 * Regravar o snapshot exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
abstract class ClassroomGoldenMasterTestCase extends IntegrationTestCase
{
    private ?CApplication $previousApp = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mountMinimalWebHarness();
    }

    protected function tearDown(): void
    {
        try {
            $this->restorePreviousApplication();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * Abre a "sessao" do usuario: escola escolhida, ano letivo e usuario que o Log grava. Chame depois de semear o
     * dataset e antes de instanciar `Classroom` (o comportamento `CAfterSaveBehavior` depende de `user->school`).
     */
    protected function openSession(string $schoolInepId, int $userId, int $year = ClassroomGoldenMasterDatasetBuilder::SCHOOL_YEAR): void
    {
        $user = Yii::app()->user;
        $user->school = $schoolInepId;
        $user->year = $year;
        $user->loginInfos = (object) ['id' => $userId];
        $user->recordedFlashes = [];
    }

    /**
     * Compara o resultado com o snapshot (chaves ja ordenadas pelo runner). `GM_UPDATE=1` regrava o arquivo.
     *
     * @param array<string, mixed> $actual
     */
    protected function assertMatchesSnapshot(string $snapshotRelativePath, array $actual, string $failureMessage): void
    {
        $actualJson = json_encode(
            $actual,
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
        self::assertSame($expectedJson, $actualJson, $failureMessage);
    }

    /**
     * Monta uma CWebApplication minima compartilhando a mesma CDbConnection (e transacao aberta) do
     * IntegrationTestCase, com controller falso para o TLog e usuario guest (TagModel::save() nao consulta papeis).
     */
    private function mountMinimalWebHarness(): void
    {
        $rootDir = dirname(__DIR__, 4);
        $this->previousApp = Yii::app();
        $sharedDb = $this->db();

        /** @var list<string> $imports */
        $imports = require $rootDir . '/app/config/parts/imports.php';

        Yii::setApplication(null);
        $webApp = new CWebApplication([
            'basePath' => $rootDir . '/app',
            'name' => 'TAG Classroom Golden Master Harness',
            'import' => $imports,
            'components' => [
                'cache' => ['class' => 'system.caching.CDummyCache'],
            ],
        ]);
        $webApp->setComponent('db', $sharedDb);
        $webApp->setComponent('user', new class () extends CApplicationComponent {
            public bool $isGuest = true;
            public ?string $school = null;
            public int $year = ClassroomGoldenMasterDatasetBuilder::SCHOOL_YEAR;
            public ?stdClass $loginInfos = null;

            /** @var array<string, string> */
            public array $recordedFlashes = [];

            public function setFlash(string $key, string $value, mixed $defaultValue = null): void
            {
                $this->recordedFlashes[$key] = $value;
            }
        });

        $fakeModule = new class ('classroom', null) extends CWebModule {
        };
        $fakeController = new CController('default', $fakeModule);
        $fakeController->setAction(new CInlineAction($fakeController, 'goldenMaster'));
        $webApp->setController($fakeController);

        Yii::import('application.behaviors.CAfterSaveBehavior', true);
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
