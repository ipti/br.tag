<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Health;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;

final class StudentHealthRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testCreateUpdateSummaryAndDeleteImcWithAllergiesAndAtomicRollback(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        foreach ([1 => 'Desnutrição Grave', 2 => 'Desnutrição Moderada', 3 => 'Desnutrição', 4 => 'Normal', 5 => 'Sobrepeso', 6 => 'Obesidade'] as $id => $label) {
            $this->db()->createCommand(
                'INSERT IGNORE INTO student_imc_classification (id, classification) VALUES (:id, :label)',
            )->execute([':id' => $id, ':label' => $label]);
        }

        $studentId = $builder->insertExistingStudent('Aluno Saude Repo', [
            'inep_id' => '991800000001',
            'birthday' => '15/03/2016',
            'sex' => 1,
        ]);

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );
        $otherSchoolManager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: '00000000',
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new StudentHealthRepository();

        // 1. Escopo bloqueia outra escola
        try {
            $repo->assertScopedStudentExists($studentId, $otherSchoolManager);
            self::fail('Esperava NotFoundException para aluno de outra escola.');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }

        // 2. Resumo sem IMC devolve nulos sem erro
        $emptySummary = $repo->getImcSummary($studentId, $manager);
        self::assertNull($emptySummary->highest);
        self::assertNull($emptySummary->lowest);
        self::assertNull($emptySummary->variationRate);

        // 3. Criacao com alergia alimentar
        $created = $repo->createImc(
            studentId: $studentId,
            imcAttributes: ['height' => '140', 'weight' => '35.00', 'IMC' => '17.86'],
            disorderAttributes: ['food_allergies' => 1],
            identificationAttributes: ['deficiency_type_autism' => 0],
            foodAllergyTypes: ['LEITE', 'OUTRAS'],
            foodAllergyOther: 'Amendoim',
            today: '2026-04-15',
        );
        self::assertTrue($created->saved);
        self::assertNotNull($created->imcId);
        $imcId = $created->imcId;

        $summary = $repo->getImcSummary($studentId, $manager);
        self::assertSame(17.86, $summary->highest);
        self::assertSame(17.86, $summary->lowest);
        self::assertSame('0.00', $summary->variationRate);

        // 4. Update com rollback atomico quando identification falha validacao (nome vazio)
        $failedUpdate = $repo->updateImc(
            imcId: $imcId,
            imcAttributes: ['height' => '150', 'weight' => '50.00', 'IMC' => '22.22'],
            disorderHistoryAttributes: ['food_allergies' => 0],
            identificationAttributes: ['name' => ''],
            foodAllergyTypes: [],
            foodAllergyOther: '',
            today: '2026-04-15',
            user: $manager,
            rollbackOnFailure: true,
        );
        self::assertFalse($failedUpdate->saved);

        $storedImc = (float) $this->db()->createCommand(
            'SELECT IMC FROM student_imc WHERE id = :id',
        )->queryScalar([':id' => $imcId]);
        self::assertSame(17.86, $storedImc);

        // 5. Delete
        self::assertSame($studentId, $repo->deleteImc($imcId, $manager));
        $remaining = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_imc WHERE id = :id',
        )->queryScalar([':id' => $imcId]);
        self::assertSame(0, $remaining);
    }
}
