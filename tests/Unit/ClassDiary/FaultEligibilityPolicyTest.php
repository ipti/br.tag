<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Domain\EnrollmentWindow;
use Tag\ClassDiary\Domain\FaultEligibilityPolicy;

/**
 * Testes unitarios da politica pura `FaultEligibilityPolicy` e de `EnrollmentWindow`.
 */
final class FaultEligibilityPolicyTest extends TestCase
{
    private FaultEligibilityPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new FaultEligibilityPolicy();
    }

    /**
     * @return iterable<string, array{EnrollmentWindow, bool, bool}>
     */
    public static function eligibilityMatrixProvider(): iterable
    {
        // Data da aula de referencia: 10/03/2020
        // #1387: status 1 unificado (elegivel se enrollment_date nula ou classDate >= enrollment_date)
        yield 'status 1 matricula antes' => [
            EnrollmentWindow::fromRaw(1, '2020-03-09', null, null, null),
            true,
            true,
        ];
        yield 'status 1 matricula igual' => [
            EnrollmentWindow::fromRaw(1, '2020-03-10', null, null, null),
            true,
            true,
        ];
        yield 'status 1 matricula depois' => [
            EnrollmentWindow::fromRaw(1, '2020-03-11', null, null, null),
            false,
            false,
        ];
        yield 'status 1 sem enrollment_date' => [
            EnrollmentWindow::fromRaw(1, null, null, null, null),
            true,
            true,
        ];
        yield 'status 2 transferencia antes' => [
            EnrollmentWindow::fromRaw(2, null, '2020-03-09', null, null),
            false,
            false,
        ];
        yield 'status 2 transferencia igual' => [
            EnrollmentWindow::fromRaw(2, null, '2020-03-10', null, null),
            true,
            true,
        ];
        yield 'status 2 transferencia depois' => [
            EnrollmentWindow::fromRaw(2, null, '2020-03-11', null, null),
            true,
            true,
        ];
        yield 'status 2 sem transfer_date' => [
            EnrollmentWindow::fromRaw(2, null, null, null, null),
            false,
            false,
        ];
        yield 'status 11 falecido' => [
            EnrollmentWindow::fromRaw(11, null, null, null, null),
            false,
            false,
        ];
        // #1389: status 13 elegivel fora do periodo de ausencia (classDate < transfer OU classDate >= readmission)
        yield 'status 13 ambas nulas' => [
            EnrollmentWindow::fromRaw(13, null, null, null, null),
            true,
            true,
        ];
        yield 'status 13 dentro do periodo de ausencia' => [
            EnrollmentWindow::fromRaw(13, null, null, '20/03/2020', '05/03/2020'),
            false,
            false,
        ];
        yield 'status 13 antes da transferencia e readmissao' => [
            EnrollmentWindow::fromRaw(13, null, null, '20/03/2020', '15/03/2020'),
            true,
            true,
        ];
        yield 'status 13 depois da readmissao e transferencia' => [
            EnrollmentWindow::fromRaw(13, null, null, '05/03/2020', '01/03/2020'),
            true,
            true,
        ];
        yield 'status 13 somente readmissao futura' => [
            EnrollmentWindow::fromRaw(13, null, null, '20/03/2020', null),
            false,
            false,
        ];
        yield 'status 13 somente transferencia passada' => [
            EnrollmentWindow::fromRaw(13, null, null, null, '05/03/2020'),
            false,
            false,
        ];
        yield 'status 3 outro' => [
            EnrollmentWindow::fromRaw(3, null, null, null, null),
            true,
            true,
        ];
        yield 'status 6 outro' => [
            EnrollmentWindow::fromRaw(6, null, null, null, null),
            true,
            true,
        ];
        yield 'status vazio' => [
            EnrollmentWindow::fromRaw('', null, null, null, null),
            true,
            true,
        ];
        yield 'status null' => [
            EnrollmentWindow::fromRaw(null, null, null, null, null),
            true,
            true,
        ];
    }

    #[DataProvider('eligibilityMatrixProvider')]
    public function testEligibilityMatchesBothLegacyModes(
        EnrollmentWindow $window,
        bool $expectedWithEnrollmentDate,
        bool $expectedWithoutEnrollmentDate,
    ): void {
        $classDate = new DateTimeImmutable('2020-03-10');

        self::assertSame(
            $expectedWithEnrollmentDate,
            $this->policy->isEligible($window, $classDate, true),
        );
        self::assertSame(
            $expectedWithoutEnrollmentDate,
            $this->policy->isEligible($window, $classDate, false),
        );
    }

    public function testEnrollmentWindowAcceptsNonZeroPaddedDatesAndIgnoresMalformedDates(): void
    {
        $validUnpadded = EnrollmentWindow::fromRaw(13, '2020-3-9', '2020-3-10', '20/3/2020', '5/3/2020');
        self::assertSame('2020-03-09', $validUnpadded->enrollmentDate?->format('Y-m-d'));
        self::assertSame('2020-03-10', $validUnpadded->transferDate?->format('Y-m-d'));
        self::assertSame('2020-03-20', $validUnpadded->schoolReadmissionDate?->format('Y-m-d'));
        self::assertSame('2020-03-05', $validUnpadded->classTransferDate?->format('Y-m-d'));
        self::assertFalse($this->policy->isEligible($validUnpadded, new DateTimeImmutable('2020-03-10'), true));
        self::assertTrue($this->policy->isEligible($validUnpadded, new DateTimeImmutable('2020-03-20'), true));

        $malformed = EnrollmentWindow::fromRaw(' 1 ', 'not-a-date', '', '99/99/9999', 123);

        self::assertSame('1', $malformed->status);
        self::assertNull($malformed->enrollmentDate);
        self::assertNull($malformed->transferDate);
        self::assertNull($malformed->schoolReadmissionDate);
        self::assertNull($malformed->classTransferDate);
    }
}
