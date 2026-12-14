<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Health;

use DateTimeImmutable;

/**
 * Politica pura de classificacao de IMC (infantil OMS 5-18 anos e adulto),
 * reproduzindo exatamente as tabelas e fronteiras de `app/extensions/imc/IMC.php`.
 */
final class ImcClassifier
{
    public const int DESNUTRICAO_GRAVE = 1;
    public const int DESNUTRICAO_MODERADA = 2;
    public const int DESNUTRICAO = 3;
    public const int NORMAL = 4;
    public const int SOBREPESO = 5;
    public const int OBESIDADE = 6;

    /**
     * Tabelas de classificacao do IMC infantil (5 a 18 anos) por genero.
     *
     * @var array{masculino: array<int, array{float, float, float, float, float}>, feminino: array<int, array{float, float, float, float, float}>}
     */
    private const array CHILD_TABLES = [
        'masculino' => [
            5 => [12.1, 12.9, 16.6, 18.3, 18.4],
            6 => [12.1, 12.9, 16.8, 18.5, 18.6],
            7 => [12.3, 13.0, 17.0, 19.0, 19.1],
            8 => [12.4, 13.2, 17.4, 19.7, 19.8],
            9 => [12.6, 13.4, 17.9, 20.5, 20.6],
            10 => [12.8, 13.6, 18.5, 21.4, 21.5],
            11 => [13.1, 14.0, 19.2, 22.5, 22.6],
            12 => [13.4, 14.4, 19.9, 23.6, 23.7],
            13 => [13.8, 14.8, 20.8, 24.8, 24.9],
            14 => [14.3, 15.4, 21.8, 25.9, 26.0],
            15 => [14.7, 15.9, 22.7, 27.0, 27.1],
            16 => [15.1, 16.4, 23.5, 27.9, 28.0],
            17 => [15.4, 16.8, 24.3, 28.6, 28.7],
            18 => [15.7, 17.2, 24.9, 29.2, 29.3],
        ],
        'feminino' => [
            5 => [11.8, 12.6, 16.9, 18.9, 19.0],
            6 => [11.7, 12.6, 17.0, 19.2, 19.3],
            7 => [11.8, 12.6, 17.3, 19.8, 19.9],
            8 => [11.9, 12.8, 17.7, 20.6, 20.7],
            9 => [12.1, 13.0, 18.3, 21.5, 21.6],
            10 => [12.4, 13.4, 19.0, 22.6, 22.7],
            11 => [12.7, 13.8, 19.9, 23.7, 23.8],
            12 => [13.2, 14.3, 20.8, 25.0, 25.1],
            13 => [13.6, 14.8, 21.8, 26.2, 26.3],
            14 => [14.0, 15.3, 22.7, 27.3, 27.4],
            15 => [14.4, 15.8, 23.5, 28.2, 28.3],
            16 => [14.6, 16.1, 24.1, 28.9, 29.0],
            17 => [14.7, 16.3, 24.5, 29.3, 29.4],
            18 => [14.7, 16.3, 24.8, 29.5, 29.6],
        ],
    ];

    public static function classify(float $imc, int $ageYears, string $sex): ?int
    {
        if ($ageYears >= 5 && $ageYears <= 18) {
            $gender = ($sex === '1' || $sex === 'masculino') ? 'masculino' : 'feminino';

            return self::classifyChild($imc, $ageYears, $gender);
        }

        return self::classifyAdult($imc);
    }

    public static function classifyAdult(float $imc): ?int
    {
        if ($imc < 19.0) {
            return self::DESNUTRICAO;
        }
        if ($imc < 24.9) {
            return self::NORMAL;
        }
        if ($imc >= 25.0 && $imc < 29.9) {
            return self::SOBREPESO;
        }
        if ($imc >= 30.0) {
            return self::OBESIDADE;
        }

        // Preserva lacunas legadas [24.9, 25.0) e [29.9, 30.0) que retornam null (R4-STUDENT-09 / #1501).
        return null;
    }

    public static function classifyChild(float $imc, int $ageYears, string $gender): int
    {
        $tableKey = $gender === 'masculino' ? 'masculino' : 'feminino';
        $thresholds = self::CHILD_TABLES[$tableKey][$ageYears] ?? null;
        if ($thresholds === null) {
            return self::classifyAdult($imc) ?? self::NORMAL;
        }

        if ($imc <= $thresholds[0]) {
            return self::DESNUTRICAO_GRAVE;
        }
        if ($imc <= $thresholds[1]) {
            return self::DESNUTRICAO_MODERADA;
        }
        if ($imc <= $thresholds[2]) {
            return self::NORMAL;
        }
        if ($imc <= $thresholds[3]) {
            return self::SOBREPESO;
        }

        return self::OBESIDADE;
    }

    public static function calculateAgeYears(string $birthday, string $todayYmd): int
    {
        $birthDate = DateTimeImmutable::createFromFormat('!d/m/Y', $birthday);
        if ($birthDate === false) {
            $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthday);
        }
        $today = DateTimeImmutable::createFromFormat('!Y-m-d', $todayYmd);

        if ($birthDate === false || $today === false) {
            return 0;
        }

        return $today->diff($birthDate)->y;
    }
}
