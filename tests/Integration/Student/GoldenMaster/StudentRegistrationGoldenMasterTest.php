<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CModel;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;

use function date;
use function is_array;
use function sprintf;

/**
 * Golden master do cadastro de aluno (`StudentController::actionCreate`, R4-STUDENT-04).
 *
 * Caracteriza o comportamento ATUAL do controller legado (incluindo falhas parciais sem transacao,
 * vacinas gravadas com `$saved = false`, `student_fk` recebendo `inep_id` e mensagens de duplicidade)
 * sem alterar codigo de producao.
 *
 * Regravar o snapshot exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
final class StudentRegistrationGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/registration/snapshot.json';

    public function testActionCreateMatchesGoldenMasterSnapshot(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();

        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $classroomId = $base['classrooms']['turma-1'];
        $vaccine1 = $base['vaccines']['vacina-1'];
        $vaccine2 = $base['vaccines']['vacina-2'];

        $classroomLabels = [$classroomId => '<turma-1>', $base['classrooms']['turma-2'] => '<turma-2>'];
        $vaccineLabels = [$vaccine1 => '<vacina-1>', $vaccine2 => '<vacina-2>'];

        $duplicateCpf = $builder->nextValidCpf();
        $duplicateTerm = 'DUP99901';
        $builder->insertExistingStudent(
            'Aluno Preexistente Duplicidade',
            [],
            ['cpf' => $duplicateCpf, 'civil_certification_term_number' => $duplicateTerm]
        );

        $cases = [
            'a_sem_matricula' => $builder->buildValidRegistrationPost('A Sem Matricula'),
            'b_com_matricula_status_1' => $builder->buildValidRegistrationPost('B Matricula Status 1', [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $classroomId,
                    'status' => '1',
                    'enrollment_date' => '01/02/2026',
                ],
            ]),
            'c_com_matricula_status_outro_data_valida' => $builder->buildValidRegistrationPost('C Matricula Data Valida', [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $classroomId,
                    'status' => '2',
                    'enrollment_date' => '15/03/2026',
                ],
            ]),
            'd1_com_matricula_status_outro_data_invalida' => $builder->buildValidRegistrationPost('D1 Matricula Data Invalida', [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $classroomId,
                    'status' => '2',
                    'enrollment_date' => 'data-invalida',
                ],
            ]),
            'd2_com_matricula_status_outro_data_vazia' => $builder->buildValidRegistrationPost('D2 Matricula Data Vazia', [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $classroomId,
                    'status' => '2',
                    'enrollment_date' => '',
                ],
            ]),
            'e_cpf_duplicado' => $builder->buildValidRegistrationPost('E CPF Duplicado', [
                'StudentDocumentsAndAddress' => [
                    'cpf' => $duplicateCpf,
                ],
            ]),
            'f_termo_certidao_duplicado' => $builder->buildValidRegistrationPost('F Termo Duplicado', [
                'StudentDocumentsAndAddress' => [
                    'civil_certification_term_number' => $duplicateTerm,
                ],
            ]),
            'g_com_vacinas' => $builder->buildValidRegistrationPost('G Com Vacinas', [
                'Vaccine' => [
                    'vaccine_id' => [(string) $vaccine1, (string) $vaccine2],
                ],
            ]),
            'h_falta_campo_obrigatorio_ficha' => $builder->buildValidRegistrationPost('H Falta Obrigatorio', [
                'StudentIdentification' => [
                    'name' => '',
                ],
            ]),
            'i_matricula_invalida_com_vacinas' => $builder->buildValidRegistrationPost('I Matricula Invalida', [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $classroomId,
                    'status' => 'invalido',
                    'enrollment_date' => '15/03/2026',
                ],
                'Vaccine' => [
                    'vaccine_id' => [(string) $vaccine1, (string) $vaccine2],
                ],
            ]),
            'j_id_indigenous_people_vazio' => $builder->buildValidRegistrationPost('J Indigena Vazio', [
                'StudentIdentification' => [
                    'id_indigenous_people' => '',
                ],
            ]),
            'k_falha_restricoes_estado_parcial' => $builder->buildValidRegistrationPost('K Falha Restricoes', [
                'StudentRestrictions' => [
                    'celiac' => 'invalido',
                ],
            ]),
        ];

        $results = [];
        foreach ($cases as $caseName => $postPayload) {
            $results[$caseName] = $this->runCreateCase(
                $postPayload,
                $base['userId'],
                $classroomLabels,
                $vaccineLabels
            );
        }

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    /**
     * Executa um cenario de `actionCreate()` dentro de um SAVEPOINT isolado e devolve
     * desfecho, flashes e linhas gravadas ja normalizadas.
     *
     * @param array<string, mixed> $postPayload
     * @param array<int, string>   $classroomLabels
     * @param array<int, string>   $vaccineLabels
     *
     * @return array<string, mixed>
     */
    private function runCreateCase(
        array $postPayload,
        int $userId,
        array $classroomLabels,
        array $vaccineLabels
    ): array {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_student_create_case')->execute();

        try {
            $watermarks = $this->captureWatermarks();
            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableStudentController('create');
            $this->runTerminableAction(static function () use ($controller): void {
                $controller->actionCreate();
            });

            $today = date('Y-m-d');
            $rows = $this->collectNewRows($watermarks, $userId, $classroomLabels, $vaccineLabels, $today);
            $studentIdMap = $rows['_studentIdMap'];
            unset($rows['_studentIdMap']);

            return [
                'outcome' => $this->normalizeOutcome($controller, $studentIdMap),
                'flashes' => $this->getRecordedFlashes(),
                'rows' => $rows,
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_student_create_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_student_create_case')->execute();
        }
    }

    /** @return array<string, int> */
    private function captureWatermarks(): array
    {
        $tables = [
            'student_identification',
            'student_documents_and_address',
            'student_restrictions',
            'student_disorder',
            'student_enrollment',
            'student_vaccine',
            'log',
        ];

        $watermarks = [];
        foreach ($tables as $table) {
            $maxId = $this->db()->createCommand(sprintf('SELECT COALESCE(MAX(id), 0) FROM %s', $table))->queryScalar();
            $watermarks[$table] = (int) $maxId;
        }

        return $watermarks;
    }

    /**
     * @param array<string, int> $watermarks
     * @param array<int, string> $classroomLabels
     * @param array<int, string> $vaccineLabels
     *
     * @return array<string, mixed>
     */
    private function collectNewRows(
        array $watermarks,
        int $userId,
        array $classroomLabels,
        array $vaccineLabels,
        string $today
    ): array {
        $db = $this->db();

        /** @var list<array<string, mixed>> $identRows */
        $identRows = $db->createCommand(
            'SELECT id, school_inep_id_fk, inep_id, name, birthday, sex, color_race, filiation, filiation_1, '
            . 'nationality, edcenso_nation_fk, deficiency, send_year, id_indigenous_people, last_change '
            . 'FROM student_identification WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['student_identification']]);

        /** @var array<int, string> $studentIdMap */
        $studentIdMap = [];
        $normalizedIdent = [];
        foreach ($identRows as $idx => $row) {
            $realId = (int) $row['id'];
            $symbolic = sprintf('<student_%d>', $idx + 1);
            $studentIdMap[$realId] = $symbolic;

            $normalizedIdent[] = [
                'id' => $symbolic,
                'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                'inep_id' => $row['inep_id'] !== null ? (string) $row['inep_id'] : null,
                'name' => (string) $row['name'],
                'birthday' => (string) $row['birthday'],
                'sex' => (int) $row['sex'],
                'color_race' => (int) $row['color_race'],
                'filiation' => (int) $row['filiation'],
                'filiation_1' => $row['filiation_1'] !== null ? (string) $row['filiation_1'] : null,
                'nationality' => (int) $row['nationality'],
                'edcenso_nation_fk' => (int) $row['edcenso_nation_fk'],
                'deficiency' => (int) $row['deficiency'],
                'send_year' => (int) $row['send_year'],
                'id_indigenous_people' => $row['id_indigenous_people'],
                'last_change' => $row['last_change'] !== null ? '<last_change>' : null,
            ];
        }

        /** @var list<array<string, mixed>> $docRows */
        $docRows = $db->createCommand(
            'SELECT id, school_inep_id_fk, student_fk, residence_zone, cpf, civil_certification_term_number '
            . 'FROM student_documents_and_address WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['student_documents_and_address']]);

        $normalizedDocs = [];
        foreach ($docRows as $row) {
            $realId = (int) $row['id'];
            $rawStudentFk = $row['student_fk'] !== null ? (string) $row['student_fk'] : null;
            $normalizedStudentFk = $rawStudentFk !== null && isset($studentIdMap[(int) $rawStudentFk])
                ? $studentIdMap[(int) $rawStudentFk]
                : $rawStudentFk;
            $normalizedDocs[] = [
                'id' => $studentIdMap[$realId] ?? sprintf('<unknown_student_%d>', $realId),
                'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                'student_fk' => $normalizedStudentFk,
                'residence_zone' => (int) $row['residence_zone'],
                'cpf' => $row['cpf'] !== null ? (string) $row['cpf'] : null,
                'civil_certification_term_number' => $row['civil_certification_term_number'] !== null
                    ? (string) $row['civil_certification_term_number']
                    : null,
            ];
        }

        /** @var list<array<string, mixed>> $restrictionRows */
        $restrictionRows = $db->createCommand(
            'SELECT id, student_fk, celiac, diabetes, hypertension, iron_deficiency_anemia, '
            . 'sickle_cell_anemia, lactose_intolerance, malnutrition, obesity, others '
            . 'FROM student_restrictions WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['student_restrictions']]);

        $normalizedRestrictions = [];
        foreach ($restrictionRows as $idx => $row) {
            $fk = (int) $row['student_fk'];
            $normalizedRestrictions[] = [
                'id' => sprintf('<restriction_%d>', $idx + 1),
                'student_fk' => $studentIdMap[$fk] ?? sprintf('<unknown_student_%d>', $fk),
                'celiac' => (int) $row['celiac'],
                'diabetes' => (int) $row['diabetes'],
                'hypertension' => (int) $row['hypertension'],
                'iron_deficiency_anemia' => (int) $row['iron_deficiency_anemia'],
                'sickle_cell_anemia' => (int) $row['sickle_cell_anemia'],
                'lactose_intolerance' => (int) $row['lactose_intolerance'],
                'malnutrition' => (int) $row['malnutrition'],
                'obesity' => (int) $row['obesity'],
                'others' => $row['others'] !== null ? (string) $row['others'] : null,
            ];
        }

        /** @var list<array<string, mixed>> $disorderRows */
        $disorderRows = $db->createCommand(
            'SELECT id, student_fk, tdah, depressao, tab, toc, tag, tod, tcne, others '
            . 'FROM student_disorder WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['student_disorder']]);

        $normalizedDisorders = [];
        foreach ($disorderRows as $idx => $row) {
            $fk = (int) $row['student_fk'];
            $normalizedDisorders[] = [
                'id' => sprintf('<disorder_%d>', $idx + 1),
                'student_fk' => $studentIdMap[$fk] ?? sprintf('<unknown_student_%d>', $fk),
                'tdah' => (int) $row['tdah'],
                'depressao' => (int) $row['depressao'],
                'tab' => (int) $row['tab'],
                'toc' => (int) $row['toc'],
                'tag' => (int) $row['tag'],
                'tod' => (int) $row['tod'],
                'tcne' => (int) $row['tcne'],
                'others' => $row['others'] !== null ? (string) $row['others'] : null,
            ];
        }

        /** @var list<array<string, mixed>> $enrollmentRows */
        $enrollmentRows = $db->createCommand(
            'SELECT id, school_inep_id_fk, student_fk, classroom_fk, status, create_date, enrollment_date, daily_order '
            . 'FROM student_enrollment WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['student_enrollment']]);

        $normalizedEnrollments = [];
        foreach ($enrollmentRows as $idx => $row) {
            $fk = (int) $row['student_fk'];
            $classFk = (int) $row['classroom_fk'];
            $enrollDate = $row['enrollment_date'] !== null ? (string) $row['enrollment_date'] : null;
            $createDate = $row['create_date'] !== null ? (string) $row['create_date'] : null;

            $normalizedEnrollments[] = [
                'id' => sprintf('<enrollment_%d>', $idx + 1),
                'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                'student_fk' => $studentIdMap[$fk] ?? sprintf('<unknown_student_%d>', $fk),
                'classroom_fk' => $classroomLabels[$classFk] ?? sprintf('<unknown_classroom_%d>', $classFk),
                'status' => $row['status'] !== null ? (int) $row['status'] : null,
                'create_date' => ($createDate === $today || $createDate === $today . ' 00:00:00') ? '<create_date>' : $createDate,
                'enrollment_date' => ($enrollDate === $today || $enrollDate === $today . ' 00:00:00') ? '<hoje>' : $enrollDate,
                'daily_order' => $row['daily_order'] !== null ? (int) $row['daily_order'] : null,
            ];
        }

        /** @var list<array<string, mixed>> $vaccineRows */
        $vaccineRows = $db->createCommand(
            'SELECT id, student_id, vaccine_id FROM student_vaccine WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['student_vaccine']]);

        $normalizedVaccines = [];
        foreach ($vaccineRows as $idx => $row) {
            $stuId = (int) $row['student_id'];
            $vacId = (int) $row['vaccine_id'];
            $normalizedVaccines[] = [
                'id' => sprintf('<student_vaccine_%d>', $idx + 1),
                'student_id' => $studentIdMap[$stuId] ?? sprintf('<unknown_student_%d>', $stuId),
                'vaccine_id' => $vaccineLabels[$vacId] ?? sprintf('<unknown_vaccine_%d>', $vacId),
            ];
        }

        /** @var list<array<string, mixed>> $logRows */
        $logRows = $db->createCommand(
            'SELECT id, reference, reference_ids, crud, date, additional_info, school_fk, user_fk '
            . 'FROM log WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $watermarks['log']]);

        $normalizedLogs = [];
        foreach ($logRows as $idx => $row) {
            $refId = (int) $row['reference_ids'];
            $logUser = (int) $row['user_fk'];
            $normalizedLogs[] = [
                'id' => sprintf('<log_%d>', $idx + 1),
                'reference' => (string) $row['reference'],
                'reference_ids' => $studentIdMap[$refId] ?? (string) $row['reference_ids'],
                'crud' => (string) $row['crud'],
                'date' => $row['date'] !== null ? '<timestamp>' : null,
                'additional_info' => $row['additional_info'] !== null ? (string) $row['additional_info'] : null,
                'school_fk' => (string) $row['school_fk'],
                'user_fk' => $logUser === $userId ? '<user_id>' : $logUser,
            ];
        }

        return [
            '_studentIdMap' => $studentIdMap,
            'student_identification' => $normalizedIdent,
            'student_documents_and_address' => $normalizedDocs,
            'student_restrictions' => $normalizedRestrictions,
            'student_disorder' => $normalizedDisorders,
            'student_enrollment' => $normalizedEnrollments,
            'student_vaccine' => $normalizedVaccines,
            'log' => $normalizedLogs,
        ];
    }

    /**
     * @param array<int, string> $studentIdMap
     *
     * @return array<string, mixed>
     */
    private function normalizeOutcome(TestableStudentController $controller, array $studentIdMap): array
    {
        if ($controller->lastRedirect !== null) {
            $url = $controller->lastRedirect['url'];
            if (is_array($url) && isset($url['sid'])) {
                $sid = (int) $url['sid'];
                $url['sid'] = $studentIdMap[$sid] ?? $url['sid'];
            }

            return [
                'type' => 'redirect',
                'statusCode' => $controller->lastRedirect['statusCode'],
                'url' => $url,
            ];
        }

        if ($controller->lastRender !== null) {
            $modelErrors = [];
            $data = $controller->lastRender['data'];
            if (is_array($data)) {
                $modelKeys = [
                    'modelStudentIdentification',
                    'modelStudentDocumentsAndAddress',
                    'modelStudentRestrictions',
                    'modelStudentDisorder',
                    'modelEnrollment',
                ];
                foreach ($modelKeys as $key) {
                    if (isset($data[$key]) && $data[$key] instanceof CModel) {
                        $errors = $data[$key]->getErrors();
                        if ($errors !== []) {
                            $modelErrors[$key] = $errors;
                        }
                    }
                }
            }

            return [
                'type' => 'render',
                'view' => $controller->lastRender['view'],
                'errors' => $modelErrors,
            ];
        }

        return ['type' => 'none'];
    }
}
