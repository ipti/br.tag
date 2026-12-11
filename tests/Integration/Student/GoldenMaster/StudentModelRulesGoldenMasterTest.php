<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CActiveRecord;
use StudentDisorder;
use StudentDocumentsAndAddress;
use StudentEnrollment;
use StudentIdentification;
use StudentRestrictions;
use Tag\Tests\Support\Builders\StudentModelRulesDatasetBuilder;

use function restore_error_handler;
use function set_error_handler;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_USER_NOTICE;

/**
 * Golden master das regras de validacao no servidor dos 5 models do modulo `student` (R4-STUDENT-08).
 *
 * Caracteriza `validate()` e `getErrors()` de `StudentIdentification`, `StudentDocumentsAndAddress`,
 * `StudentEnrollment`, `StudentRestrictions` e `StudentDisorder` sem alterar codigo de producao.
 */
final class StudentModelRulesGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/model-rules/snapshot.json';

    public function testStudentModelsValidationRulesMatchGoldenMasterSnapshot(): void
    {
        $this->mountStudentWebHarness('99000008', 2026, 1);

        $builder = new StudentModelRulesDatasetBuilder();
        $allCases = $builder->buildAllCases();

        /** @var array<string, class-string<CActiveRecord>> $modelClasses */
        $modelClasses = [
            'StudentIdentification' => StudentIdentification::class,
            'StudentDocumentsAndAddress' => StudentDocumentsAndAddress::class,
            'StudentEnrollment' => StudentEnrollment::class,
            'StudentRestrictions' => StudentRestrictions::class,
            'StudentDisorder' => StudentDisorder::class,
        ];

        $results = [];
        foreach ($modelClasses as $modelName => $className) {
            $results[$modelName] = [];
            foreach ($allCases[$modelName] as $caseName => $spec) {
                $results[$modelName][$caseName] = $this->runModelValidation($className, $spec['scenario'], $spec['attributes']);
            }
        }

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    /**
     * @param class-string<CActiveRecord> $className
     * @param array<string, mixed>        $attributes
     *
     * @return array{valid: bool, errors: array<string, list<string>>}
     */
    private function runModelValidation(string $className, string $scenario, array $attributes): array
    {
        set_error_handler(
            static fn (): bool => true,
            E_NOTICE | E_USER_NOTICE | E_DEPRECATED | E_USER_DEPRECATED
        );

        try {
            /** @var CActiveRecord $model */
            $model = new $className($scenario);
            $model->setAttributes($attributes, false);
            $valid = $model->validate();
            /** @var array<string, list<string>> $errors */
            $errors = $model->getErrors();
        } finally {
            restore_error_handler();
        }

        return [
            'valid' => $valid,
            'errors' => $errors,
        ];
    }
}
