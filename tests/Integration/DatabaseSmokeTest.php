<?php

declare(strict_types=1);

namespace Tag\Tests\Integration;

use PHPUnit\Framework\Attributes\Depends;
use Tag\Tests\Support\IntegrationTestCase;

final class DatabaseSmokeTest extends IntegrationTestCase
{
    private const string TEMP_AUTH_ITEM = '__r1_test_01_rollback_probe__';

    public function testConnectionRespondsAndReferenceTablesArePopulated(): void
    {
        $db = $this->db();

        self::assertSame('1', (string) $db->createCommand('SELECT 1')->queryScalar());

        $authItems = (int) $db->createCommand('SELECT COUNT(*) FROM auth_item')->queryScalar();
        $gradeCalculations = (int) $db->createCommand('SELECT COUNT(*) FROM grade_calculation')->queryScalar();
        $usersCount = (int) $db->createCommand('SELECT COUNT(*) FROM users')->queryScalar();
        $studentsCount = (int) $db->createCommand('SELECT COUNT(*) FROM student_identification')->queryScalar();

        self::assertGreaterThan(0, $authItems, 'Tabela de referencia auth_item deve estar populada.');
        self::assertGreaterThan(0, $gradeCalculations, 'Tabela de referencia grade_calculation deve estar populada.');
        self::assertSame(0, $usersCount, 'Schema de teste nao pode conter dados de usuarios.');
        self::assertSame(0, $studentsCount, 'Schema de teste nao pode conter dados de alunos.');
    }

    public function testTransactionIsolatesWritesStepOne(): void
    {
        $db = $this->db();

        $db->createCommand()->insert('auth_item', [
            'name' => self::TEMP_AUTH_ITEM,
            'type' => 0,
            'description' => 'Probe de rollback da suite Integration',
        ]);

        $found = (int) $db->createCommand('SELECT COUNT(*) FROM auth_item WHERE name = :name')
            ->queryScalar([':name' => self::TEMP_AUTH_ITEM]);

        self::assertSame(1, $found);
    }

    #[Depends('testTransactionIsolatesWritesStepOne')]
    public function testTransactionRollbackLeavesDatabaseClean(): void
    {
        $db = $this->db();

        $found = (int) $db->createCommand('SELECT COUNT(*) FROM auth_item WHERE name = :name')
            ->queryScalar([':name' => self::TEMP_AUTH_ITEM]);

        self::assertSame(0, $found, 'Escritas de testes anteriores devem ser desfeitas por rollback.');
    }
}
