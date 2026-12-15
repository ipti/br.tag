<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Health;

use IMC;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Student\Domain\Health\ImcClassifier;

require_once __DIR__ . '/../../../../app/extensions/imc/IMC.php';

final class ImcClassifierTest extends TestCase
{
    #[DataProvider('provideAgeBoundaryCases')]
    public function testClassifyMatchesLegacyFacadeAcrossAgeBoundariesAndSexes(
        float $imc,
        int $ageYears,
        string $sex,
        ?int $expected,
    ): void {
        self::assertSame($expected, ImcClassifier::classify($imc, $ageYears, $sex));

        $legacy = new IMC();
        $gender = ($sex === '1' || $sex === 'masculino') ? 'masculino' : 'feminino';
        $legacyResult = ($ageYears >= 5 && $ageYears <= 18)
            ? $legacy->classificarIMCInfantil($imc, $ageYears, $gender)
            : $legacy->imcSituation($imc);

        if ($legacyResult !== null) {
            self::assertSame($legacyResult, ImcClassifier::classify($imc, $ageYears, $sex));
        }
    }

    /**
     * @return iterable<string, array{float, int, string, ?int}>
     */
    public static function provideAgeBoundaryCases(): iterable
    {
        // Fronteira 4 anos -> cai na regra adulta
        yield '4 anos masculino IMC 18.5 (adulto desnutricao)' => [18.5, 4, '1', ImcClassifier::DESNUTRICAO];
        yield '4 anos feminino IMC 22.0 (adulto normal)' => [22.0, 4, '2', ImcClassifier::NORMAL];

        // Fronteira 5 anos -> tabela infantil OMS (masculino e feminino)
        yield '5 anos masculino desnutricao grave' => [12.1, 5, '1', ImcClassifier::DESNUTRICAO_GRAVE];
        yield '5 anos masculino desnutricao moderada' => [12.9, 5, '1', ImcClassifier::DESNUTRICAO_MODERADA];
        yield '5 anos masculino normal' => [16.6, 5, '1', ImcClassifier::NORMAL];
        yield '5 anos masculino sobrepeso' => [18.3, 5, '1', ImcClassifier::SOBREPESO];
        yield '5 anos masculino obesidade' => [18.4, 5, '1', ImcClassifier::OBESIDADE];

        yield '5 anos feminino desnutricao grave' => [11.8, 5, '2', ImcClassifier::DESNUTRICAO_GRAVE];
        yield '5 anos feminino desnutricao moderada' => [12.6, 5, '2', ImcClassifier::DESNUTRICAO_MODERADA];
        yield '5 anos feminino normal' => [16.9, 5, '2', ImcClassifier::NORMAL];
        yield '5 anos feminino sobrepeso' => [18.9, 5, '2', ImcClassifier::SOBREPESO];
        yield '5 anos feminino obesidade' => [19.0, 5, '2', ImcClassifier::OBESIDADE];

        // Fronteira 18 anos -> tabela infantil OMS (masculino e feminino)
        yield '18 anos masculino normal' => [24.9, 18, '1', ImcClassifier::NORMAL];
        yield '18 anos masculino obesidade' => [29.3, 18, '1', ImcClassifier::OBESIDADE];
        yield '18 anos feminino normal' => [24.8, 18, '2', ImcClassifier::NORMAL];
        yield '18 anos feminino sobrepeso' => [29.5, 18, '2', ImcClassifier::SOBREPESO];
        yield '18 anos feminino obesidade' => [29.6, 18, '2', ImcClassifier::OBESIDADE];

        // Fronteira 19 anos -> regra adulta (lacunas [24.9, 25.0) e [29.9, 30.0) fechadas em #1501)
        yield '19 anos masculino IMC 18.0 (desnutricao)' => [18.0, 19, '1', ImcClassifier::DESNUTRICAO];
        yield '19 anos masculino IMC 22.0 (normal)' => [22.0, 19, '1', ImcClassifier::NORMAL];
        yield '19 anos masculino IMC 24.95 (normal)' => [24.95, 19, '1', ImcClassifier::NORMAL];
        yield '19 anos feminino IMC 27.0 (sobrepeso)' => [27.0, 19, '2', ImcClassifier::SOBREPESO];
        yield '19 anos feminino IMC 29.95 (sobrepeso)' => [29.95, 19, '2', ImcClassifier::SOBREPESO];
        yield '19 anos feminino IMC 30.0 (obesidade)' => [30.0, 19, '2', ImcClassifier::OBESIDADE];
    }

    public function testCalculateAgeYearsAndOutOfRangeChildFallback(): void
    {
        self::assertSame(10, ImcClassifier::calculateAgeYears('15/03/2016', '2026-04-15'));
        self::assertSame(10, ImcClassifier::calculateAgeYears('2016-03-15', '2026-04-15'));
        self::assertSame(0, ImcClassifier::calculateAgeYears('data-invalida', '2026-04-15'));
        self::assertSame(ImcClassifier::NORMAL, ImcClassifier::classifyChild(22.0, 25, 'masculino'));
    }
}
