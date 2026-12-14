<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\AssistanceTypeOptions;

use function array_column;
use function array_keys;
use function array_map;

final class AssistanceTypeOptionsTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function typeProvider(): iterable
    {
        foreach ([0, 1, 2, 3, 4, 5] as $type) {
            yield "tipo {$type}" => [$type];
        }
    }

    /**
     * Os valores que o POST (ou o banco) pode trazer, incluindo os que o `==` do PHP trata de forma curiosa.
     *
     * @return iterable<string, array{mixed}>
     */
    public static function postedValueProvider(): iterable
    {
        $values = [
            'nulo (ausente)' => null,
            'inteiro 0' => 0,
            'inteiro 1' => 1,
            'inteiro 4' => 4,
            'inteiro 5' => 5,
            'texto 0' => '0',
            'texto 1' => '1',
            'texto 2' => '2',
            'texto 3' => '3',
            'texto 4' => '4',
            'texto 5' => '5',
            'texto 14' => '14',
            'texto 00' => '00',
            'texto com zero a esquerda' => '014',
            'texto com espaco no inicio' => ' 1',
            'texto com espaco no fim' => '1 ',
            'texto decimal' => '1.0',
            'texto decimal fracionado' => '1.5',
            'texto cientifico' => '1e0',
            'texto com sinal' => '+1',
            'texto negativo' => '-1',
            'texto vazio' => '',
            'texto nao numerico' => 'abc',
            'texto numero seguido de letras' => '1abc',
            'texto hexadecimal' => '0x1',
            'lista vazia' => [],
            'lista com 1' => [1],
            'decimal 1.0' => 1.0,
            'decimal 2.5' => 2.5,
            'verdadeiro' => true,
            'falso' => false,
        ];

        foreach ($values as $label => $value) {
            yield $label => [$value];
        }
    }

    #[DataProvider('postedValueProvider')]
    public function testIsPostedBehavesLikeTheLooseEqualityOfPhp(mixed $posted): void
    {
        foreach ([0, 1, 2, 3, 4, 5, 14, 38, 41, 56, 65] as $number) {
            self::assertSame($posted == $number, AssistanceTypeOptions::isPosted($posted, $number), 'número ' . $number);
        }
    }

    public function testAnAbsentTypeCountsAsNotApplicable(): void
    {
        self::assertTrue(AssistanceTypeOptions::isPosted(null, 0));
        self::assertFalse(AssistanceTypeOptions::isPosted(null, 1));
    }

    #[DataProvider('typeProvider')]
    public function testEachPostedTypeMarksOnlyItsOwnOptionWhenTheSchoolOffersEverything(int $type): void
    {
        $options = AssistanceTypeOptions::forSchool((string) $type, 1, 2);

        self::assertSame([0, 1, 2, 3, 4, 5], array_column($options, 'value'));
        $selected = [];
        foreach ($options as $option) {
            if ($option['selected']) {
                $selected[] = $option['value'];
            }
        }
        self::assertSame([$type], $selected);
    }

    public function testTheLabelsAreTheOnesTheFormShows(): void
    {
        $options = AssistanceTypeOptions::forSchool(null, 1, 1);

        self::assertSame(
            [
                'Não se Aplica',
                'Classe Hospitalar',
                'Unidade de Internação Socioeducativa',
                'Unidade Prisional',
                'Atividade Complementar',
                'Atendimento Educacional Especializado (AEE)',
            ],
            array_column($options, 'label'),
        );
    }

    /**
     * @return iterable<string, array{mixed, mixed, list<int>}>
     */
    public static function structureProvider(): iterable
    {
        yield 'sem atividade complementar e sem AEE' => [0, 0, [0, 1, 2, 3]];
        yield 'complementar 1, AEE 0' => [1, 0, [0, 1, 2, 3, 4]];
        yield 'complementar 2, AEE 1' => [2, 1, [0, 1, 2, 3, 4, 5]];
        yield 'complementar 0, AEE 2' => [0, 2, [0, 1, 2, 3, 5]];
        yield 'complementar 3 nao oferece' => [3, 3, [0, 1, 2, 3]];
        yield 'valores nulos' => [null, null, [0, 1, 2, 3]];
        yield 'valores em texto' => ['1', '2', [0, 1, 2, 3, 4, 5]];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('structureProvider')]
    public function testComplementaryAndAeeAreOnlyOfferedWhenTheSchoolStructureMarksOneOrTwo(mixed $complementary, mixed $aee, array $expected): void
    {
        $options = AssistanceTypeOptions::forSchool(0, $complementary, $aee);

        self::assertSame($expected, array_map(static fn (array $option): int => $option['value'], $options));
    }

    #[DataProvider('typeProvider')]
    public function testMaisEducacaoIsOnlyForTypesOneAndFive(int $type): void
    {
        self::assertSame($type === 1 || $type === 5, AssistanceTypeOptions::maisEducacao((string) $type));
    }

    #[DataProvider('typeProvider')]
    public function testAeeActivityIsOffOnlyForTypeFive(int $type): void
    {
        self::assertSame($type !== 5, AssistanceTypeOptions::aeeActivity((string) $type));
    }

    #[DataProvider('typeProvider')]
    public function testTheModalitiesComeOutForEveryTypeBecauseOfTheLegacyTautology(int $type): void
    {
        // Preservado (issue do card 09): `$at != 4 || $at != 5` é sempre verdadeiro.
        self::assertTrue(AssistanceTypeOptions::showsModality((string) $type));
    }

    public function testTheModalitiesComeOutForAbsentAndUnknownTypesToo(): void
    {
        self::assertTrue(AssistanceTypeOptions::showsModality(null));
        self::assertTrue(AssistanceTypeOptions::showsModality('abc'));
        self::assertTrue(AssistanceTypeOptions::showsModality(['4']));
    }

    /**
     * @return iterable<string, array{mixed, list<int>}>
     */
    public static function modalityProvider(): iterable
    {
        yield 'modalidade 1' => ['1', [1]];
        yield 'modalidade 2' => [2, [2]];
        yield 'modalidade 3' => ['3', [3]];
        yield 'ausente' => [null, []];
        yield 'fora da lista' => ['4', []];
        yield 'texto' => ['abc', []];
    }

    /**
     * @param list<int> $selected
     */
    #[DataProvider('modalityProvider')]
    public function testTheThreeModalitiesAreListedWithThePostedOneMarked(mixed $posted, array $selected): void
    {
        $options = AssistanceTypeOptions::modalities($posted);

        self::assertSame([1, 2, 3], array_column($options, 'value'));
        self::assertSame(
            ['Ensino Regular', 'Educação Especial - Modalidade Substitutiva', 'Educação de Jovens e Adultos (EJA)'],
            array_column($options, 'label'),
        );
        $marked = [];
        foreach ($options as $option) {
            if ($option['selected']) {
                $marked[] = $option['value'];
            }
        }
        self::assertSame($selected, $marked);
    }

    public function testEveryOptionHasTheExpectedKeys(): void
    {
        foreach (AssistanceTypeOptions::forSchool(0, 1, 1) as $option) {
            self::assertSame(['value', 'label', 'selected'], array_keys($option));
        }
    }
}
