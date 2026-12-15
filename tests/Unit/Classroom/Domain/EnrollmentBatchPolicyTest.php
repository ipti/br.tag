<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Classroom\Domain\EnrollmentBatchPolicy;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

final class EnrollmentBatchPolicyTest extends TestCase
{
    private const int CLASSROOM = 10;

    public function testAValidBatchPasses(): void
    {
        $this->expectNotToPerformAssertions();

        EnrollmentBatchPolicy::verify(
            EnrollmentBatchKind::StageAndStatus,
            self::CLASSROOM,
            [1 => ['edcenso_stage_vs_modality_fk' => '14', 'status' => '1'], 2 => ['edcenso_stage_vs_modality_fk' => '15', 'status' => '6']],
            [1 => self::CLASSROOM, 2 => self::CLASSROOM],
        );
    }

    public function testTransportAndReenrollmentAcceptAnyMarkValue(): void
    {
        $this->expectNotToPerformAssertions();

        EnrollmentBatchPolicy::verify(EnrollmentBatchKind::Transport, self::CLASSROOM, [1 => [], 2 => ['public_transport' => 'qualquer']], [1 => self::CLASSROOM, 2 => self::CLASSROOM]);
        EnrollmentBatchPolicy::verify(EnrollmentBatchKind::Reenrollment, self::CLASSROOM, [1 => ['reenrollment' => ['x']]], [1 => self::CLASSROOM]);
    }

    public function testMissingEnrollmentIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        EnrollmentBatchPolicy::verify(
            EnrollmentBatchKind::StageAndStatus,
            self::CLASSROOM,
            [1 => $this->stageStatus('14', '1'), 999999999 => $this->stageStatus('14', '1')],
            [1 => self::CLASSROOM],
        );
    }

    public function testEnrollmentOfAnotherClassroomIsDenied(): void
    {
        $this->expectException(AccessDeniedException::class);

        EnrollmentBatchPolicy::verify(
            EnrollmentBatchKind::StageAndStatus,
            self::CLASSROOM,
            [1 => $this->stageStatus('14', '1'), 2 => $this->stageStatus('14', '1')],
            [1 => self::CLASSROOM, 2 => 11],
        );
    }

    public function testMissingBeatsAnotherClassroom(): void
    {
        $this->expectException(NotFoundException::class);

        EnrollmentBatchPolicy::verify(
            EnrollmentBatchKind::StageAndStatus,
            self::CLASSROOM,
            [2 => $this->stageStatus('14', '1'), 999999999 => $this->stageStatus('14', '1')],
            [2 => 11],
        );
    }

    public function testAnotherClassroomBeatsInvalidValues(): void
    {
        $this->expectException(AccessDeniedException::class);

        EnrollmentBatchPolicy::verify(
            EnrollmentBatchKind::StageAndStatus,
            self::CLASSROOM,
            [1 => $this->stageStatus('999', '99'), 2 => $this->stageStatus('14', '1')],
            [1 => self::CLASSROOM, 2 => 11],
        );
    }

    /**
     * @return iterable<string, array{EnrollmentBatchKind, array<array-key, mixed>, string}>
     */
    public static function invalidFieldsProvider(): iterable
    {
        yield 'etapa 3 (fora da lista fixa)' => [EnrollmentBatchKind::StageAndStatus, ['edcenso_stage_vs_modality_fk' => '3', 'status' => '1'], 'edcenso_stage_vs_modality_fk'];
        yield 'etapa não numérica' => [EnrollmentBatchKind::StageAndStatus, ['edcenso_stage_vs_modality_fk' => 'abc', 'status' => '1'], 'edcenso_stage_vs_modality_fk'];
        yield 'etapa ausente' => [EnrollmentBatchKind::StageAndStatus, ['status' => '1'], 'edcenso_stage_vs_modality_fk'];
        yield 'etapa com espaço' => [EnrollmentBatchKind::StageAndStatus, ['edcenso_stage_vs_modality_fk' => ' 15', 'status' => '1'], 'edcenso_stage_vs_modality_fk'];
        yield 'situação 99' => [EnrollmentBatchKind::StageAndStatus, ['edcenso_stage_vs_modality_fk' => '15', 'status' => '99'], 'status'];
        yield 'situação 0' => [EnrollmentBatchKind::StageAndStatus, ['edcenso_stage_vs_modality_fk' => '15', 'status' => '0'], 'status'];
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    #[DataProvider('invalidFieldsProvider')]
    public function testValueOutsideTheOptionsIsRejected(EnrollmentBatchKind $kind, array $fields, string $field): void
    {
        try {
            EnrollmentBatchPolicy::verify($kind, self::CLASSROOM, [1 => $fields], [1 => self::CLASSROOM]);
            self::fail('Era esperada a recusa do valor.');
        } catch (ValidationFailedException $exception) {
            self::assertSame([$field], array_keys($exception->errors()));
        }
    }

    public function testOneInvalidRowRejectsTheWholeBatch(): void
    {
        $this->expectException(ValidationFailedException::class);

        EnrollmentBatchPolicy::verify(
            EnrollmentBatchKind::StageAndStatus,
            self::CLASSROOM,
            [1 => $this->stageStatus('14', '1'), 2 => $this->stageStatus('3', '1')],
            [1 => self::CLASSROOM, 2 => self::CLASSROOM],
        );
    }

    public function testEveryOfferedStageIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        foreach (EnrollmentBatchKind::STAGE_OPTION_IDS as $stage) {
            EnrollmentBatchPolicy::assertValuesAreOffered(EnrollmentBatchKind::StageAndStatus, [1 => ['edcenso_stage_vs_modality_fk' => (string) $stage, 'status' => '1']]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function stageStatus(string $stage, string $status): array
    {
        return ['edcenso_stage_vs_modality_fk' => $stage, 'status' => $status];
    }
}
