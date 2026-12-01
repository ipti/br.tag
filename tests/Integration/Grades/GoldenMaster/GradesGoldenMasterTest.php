<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\GoldenMaster;

use CApplication;
use CApplicationComponent;
use CController;
use CInlineAction;
use CWebApplication;
use CWebModule;
use RuntimeException;
use Tag\Tests\Support\Builders\GradesGoldenMasterDatasetBuilder;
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
 * Golden master do calculo de notas e situacao do aluno (R2-GRADES-01).
 *
 * Grava e verifica o comportamento ATUAL dos usecases legados de `app/modules/grades`
 * sem alterar codigo de producao. Todos os dados sao sinteticos (semente fixa) e
 * isolados na transacao do `IntegrationTestCase`.
 *
 * Regravar o snapshot exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
final class GradesGoldenMasterTest extends IntegrationTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/grades-golden-master/snapshot.json';

    private ?CApplication $previousApp = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Contorno deterministico no harness: GetGradeUnitiesByDisciplineUsecase faz
        // `GROUP BY gu.id` sem `ORDER BY`. No MySQL 8.0, tabelas temporarias em memoria
        // (TempTable/MEMORY) usam hash e devolvem `gu.id` em ordem nao deterministica.
        // Com `big_tables = ON`, o MySQL usa tabela temporaria InnoDB (B-Tree em `gu.id`),
        // garantindo ordem `gu.id ASC` deterministica em qualquer ambiente/CI.
        // Bug de producao registrado em GradesKnownBugsTest e no Handoff de R2-GRADES-01.
        $this->db()->createCommand('SET SESSION big_tables = ON')->execute();

        $this->mountMinimalWebHarness();
    }

    protected function tearDown(): void
    {
        try {
            $this->restorePreviousApplication();
            $this->db()->createCommand('SET SESSION big_tables = OFF')->execute();
        } finally {
            parent::tearDown();
        }
    }

    public function testLegacyGradesCalculationMatchesGoldenMasterSnapshot(): void
    {
        $builder = new GradesGoldenMasterDatasetBuilder($this->db());
        $dataset = $builder->buildAll();

        $runner = new LegacyGradesRunner(
            $dataset['schoolInepId'],
            $dataset['schoolYear'],
            $dataset['conceptAcronymsById']
        );

        $actual = $runner->runAll($dataset['scenarios']);
        $actualJson = json_encode(
            $actual,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";

        $snapshotPath = $this->snapshotPath();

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
            'Divergencia no golden master de notas! Nao regrave o snapshot sem aprovacao humana no card.'
        );
    }

    /**
     * Monta uma CWebApplication minima compartilhando a mesma CDbConnection (e transacao aberta)
     * do IntegrationTestCase, com controller falso para TLog e usuario guest para TagModel::save().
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
            'name' => 'TAG Grades Golden Master Harness',
            'import' => $imports,
            'components' => [
                'cache' => ['class' => 'system.caching.CDummyCache'],
            ],
        ]);
        $webApp->setComponent('db', $sharedDb);
        $webApp->setComponent('user', new class () extends CApplicationComponent {
            public bool $isGuest = true;
            public ?string $school = null;
            public int $year = GradesGoldenMasterDatasetBuilder::SCHOOL_YEAR;
        });

        $fakeModule = new class ('grades', null) extends CWebModule {
        };
        $fakeController = new CController('default', $fakeModule);
        $fakeController->setAction(new CInlineAction($fakeController, 'goldenMaster'));
        $webApp->setController($fakeController);

        Yii::import('application.behaviors.CAfterSaveBehavior', true);
        Yii::import('application.modules.grades.usecases.*');
        Yii::import('application.modules.grades.exceptions.*');
    }

    private function restorePreviousApplication(): void
    {
        if ($this->previousApp !== null) {
            Yii::setApplication(null);
            Yii::setApplication($this->previousApp);
            $this->previousApp = null;
        }
    }

    private function snapshotPath(): string
    {
        return dirname(__DIR__, 4) . '/' . self::SNAPSHOT_RELATIVE_PATH;
    }
}
