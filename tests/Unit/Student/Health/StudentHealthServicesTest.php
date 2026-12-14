<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Health;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Application\Health\DeleteStudentImcInput;
use Tag\Student\Application\Health\DeleteStudentImcService;
use Tag\Student\Application\Health\GetStudentImcSummaryInput;
use Tag\Student\Application\Health\GetStudentImcSummaryService;
use Tag\Student\Application\Health\RecordStudentImcInput;
use Tag\Student\Application\Health\RecordStudentImcService;
use Tag\Student\Application\Health\UpdateStudentImcInput;
use Tag\Student\Application\Health\UpdateStudentImcService;
use Tag\Student\Domain\Health\StudentHealthErrors;
use Tag\Student\Domain\Health\StudentHealthPersistenceResult;
use Tag\Student\Domain\Health\StudentImcSummary;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class StudentHealthServicesTest extends TestCase
{
    public function testInputsValidatePositiveIds(): void
    {
        $rec = RecordStudentImcInput::fromRaw('10', ['IMC' => '20'], [], [], ['LEITE', 123], 'Amendoim', '2026-04-15');
        self::assertSame(10, $rec->studentId);
        self::assertSame(['LEITE'], $rec->foodAllergyTypes);

        $upd = UpdateStudentImcInput::fromRaw('20', ['IMC' => '21'], null, null, ['OVO', null], '', '2026-04-15');
        self::assertSame(20, $upd->imcId);
        self::assertSame(['OVO'], $upd->foodAllergyTypes);

        self::assertSame(30, DeleteStudentImcInput::fromRaw('30')->imcId);
        self::assertSame(40, GetStudentImcSummaryInput::fromRaw('40')->studentId);

        foreach ([
            static fn () => RecordStudentImcInput::fromRaw('0', [], [], [], [], '', '2026-04-15'),
            static fn () => UpdateStudentImcInput::fromRaw('0', [], null, null, [], '', '2026-04-15'),
            static fn () => DeleteStudentImcInput::fromRaw('abc'),
            static fn () => GetStudentImcSummaryInput::fromRaw('-1'),
        ] as $invalidCall) {
            try {
                $invalidCall();
                self::fail('Esperava ValidationFailedException.');
            } catch (ValidationFailedException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRecordImcHandlesSuccessValidationFailureAndDbExceptionRollback(): void
    {
        $repoOk = $this->createRepositoryDouble(
            onCreate: static fn (): StudentHealthPersistenceResult => new StudentHealthPersistenceResult(
                saved: true,
                imcId: 99,
                studentId: 10,
                errors: StudentHealthErrors::empty(),
            ),
        );
        $txOk = new FakeTransactionManager();
        $resOk = (new RecordStudentImcService($repoOk, $txOk))
            ->handle(RecordStudentImcInput::fromRaw(10, [], [], [], [], '', '2026-04-15'), $this->managerUser());

        self::assertTrue($resOk->created);
        self::assertSame(99, $resOk->imcId);
        self::assertSame('success', $resOk->flashType);
        self::assertSame(RecordStudentImcService::FLASH_SUCCESS, $resOk->flashMessage);
        self::assertSame(1, $txOk->completed);

        $repoInvalid = $this->createRepositoryDouble(
            onCreate: static fn (): StudentHealthPersistenceResult => new StudentHealthPersistenceResult(
                saved: false,
                imcId: null,
                studentId: 10,
                errors: new StudentHealthErrors(imc: ['weight' => ['Obrigatório']]),
            ),
        );
        $txInvalid = new FakeTransactionManager();
        $resInvalid = (new RecordStudentImcService($repoInvalid, $txInvalid))
            ->handle(RecordStudentImcInput::fromRaw(10, [], [], [], [], '', '2026-04-15'), $this->managerUser());

        self::assertFalse($resInvalid->created);
        self::assertNull($resInvalid->flashType);
        self::assertSame(['weight' => ['Obrigatório']], $resInvalid->errors->imc);

        $repoThrow = $this->createRepositoryDouble(
            onCreate: static fn (): StudentHealthPersistenceResult => throw new RuntimeException('Falha SQL'),
        );
        $txThrow = new FakeTransactionManager();
        $resThrow = (new RecordStudentImcService($repoThrow, $txThrow))
            ->handle(RecordStudentImcInput::fromRaw(10, [], [], [], [], '', '2026-04-15'), $this->managerUser());

        self::assertFalse($resThrow->created);
        self::assertSame('error', $resThrow->flashType);
        self::assertSame(RecordStudentImcService::FLASH_ERROR, $resThrow->flashMessage);
        self::assertSame('Erro ao salvar IMC: Falha SQL', $resThrow->logError);
        self::assertSame(1, $txThrow->failed);
    }

    public function testUpdateImcCommitsOnSuccessAndRollsBackWhenAtomicFailureOccurs(): void
    {
        $repoOk = $this->createRepositoryDouble(
            onUpdate: static fn (): StudentHealthPersistenceResult => new StudentHealthPersistenceResult(
                saved: true,
                imcId: 20,
                studentId: 10,
                errors: StudentHealthErrors::empty(),
            ),
        );
        $txOk = new FakeTransactionManager();
        $resOk = (new UpdateStudentImcService($repoOk, $txOk, rollbackOnFailure: true))
            ->handle(UpdateStudentImcInput::fromRaw(20, [], null, null, [], '', '2026-04-15'), $this->managerUser());

        self::assertTrue($resOk->updated);
        self::assertSame(10, $resOk->studentId);
        self::assertSame(1, $txOk->completed);

        $repoFail = $this->createRepositoryDouble(
            onUpdate: static fn (): StudentHealthPersistenceResult => new StudentHealthPersistenceResult(
                saved: false,
                imcId: 20,
                studentId: 10,
                errors: new StudentHealthErrors(identification: ['name' => ['Inválido']]),
            ),
        );
        $txFail = new FakeTransactionManager();
        $resFail = (new UpdateStudentImcService($repoFail, $txFail, rollbackOnFailure: true))
            ->handle(UpdateStudentImcInput::fromRaw(20, [], null, null, [], '', '2026-04-15'), $this->managerUser());

        self::assertFalse($resFail->updated);
        self::assertSame(0, $txFail->completed);
        self::assertSame(1, $txFail->failed);
    }

    public function testDeleteAndSummaryServicesDelegateCleanly(): void
    {
        $summary = new StudentImcSummary(highest: 24.5, lowest: 20.0, variationRate: '22.50');
        $repo = $this->createRepositoryDouble(deleteStudentId: 10, summary: $summary);

        $delRes = (new DeleteStudentImcService($repo))
            ->handle(DeleteStudentImcInput::fromRaw(55), $this->managerUser());
        self::assertSame(55, $delRes->imcId);
        self::assertSame(10, $delRes->studentId);

        $sumRes = (new GetStudentImcSummaryService($repo))
            ->handle(GetStudentImcSummaryInput::fromRaw(10), $this->managerUser());
        self::assertSame(10, $sumRes->studentId);
        self::assertSame($summary, $sumRes->summary);
    }

    /**
     * @param (callable(): StudentHealthPersistenceResult)|null $onCreate
     * @param (callable(): StudentHealthPersistenceResult)|null $onUpdate
     */
    private function createRepositoryDouble(
        ?callable $onCreate = null,
        ?callable $onUpdate = null,
        int $deleteStudentId = 10,
        ?StudentImcSummary $summary = null,
    ): StudentHealthRepository {
        return new class ($onCreate, $onUpdate, $deleteStudentId, $summary) extends StudentHealthRepository {
            /** @var (callable(): StudentHealthPersistenceResult)|null */
            private $onCreate;

            /** @var (callable(): StudentHealthPersistenceResult)|null */
            private $onUpdate;

            /**
             * @param (callable(): StudentHealthPersistenceResult)|null $onCreate
             * @param (callable(): StudentHealthPersistenceResult)|null $onUpdate
             */
            public function __construct(
                ?callable $onCreate,
                ?callable $onUpdate,
                private readonly int $deleteStudentIdValue,
                private readonly ?StudentImcSummary $summaryValue,
            ) {
                $this->onCreate = $onCreate;
                $this->onUpdate = $onUpdate;
            }

            public function assertScopedStudentExists(int $studentId, UserContext $user): void
            {
            }

            public function createImc(
                int $studentId,
                array $imcAttributes,
                array $disorderAttributes,
                array $identificationAttributes,
                array $foodAllergyTypes,
                string $foodAllergyOther,
                string $today,
            ): StudentHealthPersistenceResult {
                if ($this->onCreate !== null) {
                    return ($this->onCreate)();
                }

                return new StudentHealthPersistenceResult(false, null, $studentId, StudentHealthErrors::empty());
            }

            public function updateImc(
                int $imcId,
                array $imcAttributes,
                ?array $disorderHistoryAttributes,
                ?array $identificationAttributes,
                array $foodAllergyTypes,
                string $foodAllergyOther,
                string $today,
                UserContext $user,
                bool $rollbackOnFailure = false,
            ): StudentHealthPersistenceResult {
                if ($this->onUpdate !== null) {
                    return ($this->onUpdate)();
                }

                return new StudentHealthPersistenceResult(false, $imcId, 0, StudentHealthErrors::empty());
            }

            public function deleteImc(int $imcId, UserContext $user): int
            {
                return $this->deleteStudentIdValue;
            }

            public function getImcSummary(int $studentId, UserContext $user): StudentImcSummary
            {
                return $this->summaryValue ?? new StudentImcSummary(null, null, null);
            }
        };
    }

    private function managerUser(): UserContext
    {
        return new UserContext(
            userId: 7,
            isMachine: false,
            school: '28000001',
            year: 2026,
            roles: ['manager'],
            scopes: [],
        );
    }
}
