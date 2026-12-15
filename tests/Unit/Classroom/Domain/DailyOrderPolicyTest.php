<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\DailyOrderPolicy;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;

use function array_keys;

final class DailyOrderPolicyTest extends TestCase
{
    public function testAlphabeticalIgnoresCaseAndAccentAndKeepsEveryPositionDistinct(): void
    {
        // Ids na ordem de criação: 1 Ana, 2 ana, 3 Álvaro, 4 Zeca, 5 e 6 João Silva.
        $positions = DailyOrderPolicy::alphabetical([1 => 'Ana', 2 => 'ana', 3 => 'Álvaro', 4 => 'Zeca', 5 => 'João Silva', 6 => 'João Silva']);

        // Álvaro antes de Ana (o acento não joga o nome para o fim), Ana e ana empatam e saem por id, os dois João Silva
        // têm posições diferentes (por id) e nenhuma posição é pulada.
        self::assertSame([3 => 1, 1 => 2, 2 => 3, 5 => 4, 6 => 5, 4 => 6], $positions);
        self::assertSame([3, 1, 2, 5, 6, 4], array_keys($positions));
    }

    public function testTheSameNamesWithTheIdsInAnotherOrderTieBreakByIdNotByInputOrder(): void
    {
        $positions = DailyOrderPolicy::alphabetical([9 => 'João Silva', 4 => 'João Silva', 7 => 'João Silva']);

        self::assertSame([4 => 1, 7 => 2, 9 => 3], $positions);
    }

    public function testEqualNamesGetDistinctPositionsWhereTheLegacyRepeatedOne(): void
    {
        self::assertSame([5 => 1, 6 => 2], DailyOrderPolicy::alphabetical([6 => 'João Silva', 5 => 'João Silva']));
    }

    public function testCapitalAndLowercaseOfTheSameLetterAreNotSeparated(): void
    {
        // Na ordem de bytes seria Zeca, bruno, Ana... (maiúsculas primeiro). Agora é Ana, bruno, Zeca.
        $positions = DailyOrderPolicy::alphabetical([1 => 'Zeca', 2 => 'bruno', 3 => 'Ana']);

        self::assertSame([3, 2, 1], array_keys($positions));
    }

    public function testAccentedInitialsSortWithTheirBaseLetter(): void
    {
        $positions = DailyOrderPolicy::alphabetical([1 => 'Érica', 2 => 'Eduardo', 3 => 'Ícaro', 4 => 'Ivo', 5 => 'Çağla', 6 => 'Carlos', 7 => 'Ñandu', 8 => 'Nair', 9 => 'Óscar', 10 => 'Ônix']);

        // Çağla ("cagla") < Carlos ("carlos"), Eduardo < Érica, Ícaro ("icaro") < Ivo, Nair < Ñandu, Ônix ("onix") < Óscar ("oscar").
        self::assertSame([5, 6, 2, 1, 3, 4, 8, 7, 10, 9], array_keys($positions));
    }

    public function testASingleNameAndNoNames(): void
    {
        self::assertSame([7 => 1], DailyOrderPolicy::alphabetical([7 => 'Beto']));
        self::assertSame([], DailyOrderPolicy::alphabetical([]));
    }

    public function testExplicitFollowsTheListOrder(): void
    {
        self::assertSame([4 => 1, 6 => 2, 2 => 3, 5 => 4, 1 => 5, 3 => 6], DailyOrderPolicy::explicit([4, 6, 2, 5, 1, 3], [1, 2, 3, 4, 5, 6]));
    }

    public function testExplicitRepeatedIdsKeepTheFirstPositionAndCountOnce(): void
    {
        self::assertSame([3 => 1, 1 => 2, 2 => 3], DailyOrderPolicy::explicit([3, 1, 3, 2], [1, 2, 3]));
    }

    public function testExplicitIgnoresIdsThatWereNotLoadedAndAppendsLoadedIdsTheListDoesNotMention(): void
    {
        self::assertSame([5 => 1, 2 => 2], DailyOrderPolicy::explicit([5, 99, 2], [2, 5]));
        self::assertSame([5 => 1, 7 => 2], DailyOrderPolicy::explicit([5], [7, 5]), 'o que a lista não cita fica no fim, na ordem carregada');
        self::assertSame([], DailyOrderPolicy::explicit([], []));
    }

    public function testClassroomOfAnExistingSingleClassroom(): void
    {
        self::assertSame(10, DailyOrderPolicy::classroomOf([1, 2, 2], [1 => 10, 2 => 10]));
    }

    public function testClassroomOfMissingEnrollmentIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        DailyOrderPolicy::classroomOf([1, 999], [1 => 10]);
    }

    public function testClassroomOfEnrollmentsFromTwoClassroomsIsDenied(): void
    {
        $this->expectException(AccessDeniedException::class);

        DailyOrderPolicy::classroomOf([1, 2], [1 => 10, 2 => 11]);
    }

    public function testMissingEnrollmentWinsOverTwoClassrooms(): void
    {
        $this->expectException(NotFoundException::class);

        DailyOrderPolicy::classroomOf([1, 2, 999], [1 => 10, 2 => 11]);
    }

    public function testAlphabeticalNormalizesNfdAccentsPunctuationAndNonAsciiCase(): void
    {
        // Issue #1518: NFD ("A\u{0301}lvaro"), pontuação ("D'Ávila" vs "Davila") e caixa UTF-8 ("Érica" vs "erica").
        $names = [
            1 => 'Zeca',
            2 => "A\u{0301}lvaro",
            3 => "D'Ávila",
            4 => 'Davila',
            5 => 'Érica',
            6 => 'erica',
        ];

        $positions = DailyOrderPolicy::alphabetical($names);

        self::assertSame([2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 1 => 6], $positions);
    }
}
