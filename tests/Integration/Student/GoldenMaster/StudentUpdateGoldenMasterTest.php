<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CModel;
use Tag\Tests\Support\Builders\StudentUpdateGoldenMasterDatasetBuilder;
use Throwable;

use function date;
use function is_array;
use function sprintf;

/**
 * Golden master da atualizacao de aluno (`StudentController::actionUpdate`, R4-STUDENT-05).
 *
 * Caracteriza o comportamento ATUAL do controller legado (incluindo excecao por data invalida/ausente
 * com ficha ja gravada, sobrescrita do flash de matricula duplicada, vacinas nao removidas ao desmarcar
 * todas e criacao sob demanda de documentos ausentes) sem alterar codigo de producao.
 *
 * Regravar o snapshot exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
final class StudentUpdateGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/update/snapshot.json';

    public function testActionUpdateMatchesGoldenMasterSnapshot(): void
    {
        $builder = new StudentUpdateGoldenMasterDatasetBuilder($this->db());
        $dataset = $builder->seedUpdateDataset();

        $this->mountStudentWebHarness($dataset['schoolInepId'], $dataset['schoolYear'], $dataset['userId']);

        $primary = $dataset['primaryStudent'];
        $other = $dataset['otherStudent'];
        $noVac = $dataset['noVaccinesStudent'];
        $noDocs = $dataset['noDocsStudent'];

        $turma1 = $dataset['classrooms']['turma-1'];
        $turma2 = $dataset['classrooms']['turma-2'];
        $vacina1 = $dataset['vaccines']['vacina-1'];
        $vacina2 = $dataset['vaccines']['vacina-2'];

        $classroomLabels = [$turma1 => '<turma-1>', $turma2 => '<turma-2>'];
        $vaccineLabels = [$vacina1 => '<vacina-1>', $vacina2 => '<vacina-2>'];

        $freshCpfB = $builder->nextValidCpf();
        $freshCpfL = $builder->nextValidCpf();

        $cases = [
            'a_altera_so_ficha' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    'Aluno GM Update Nome Alterado',
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term']
                ),
            ],
            'b_cpf_novo' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $freshCpfB,
                    $primary['term']
                ),
            ],
            'c_cpf_de_outro_aluno' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    'Nome Nao Deve Ser Gravado',
                    $primary['inep_id'],
                    $other['cpf'],
                    $primary['term']
                ),
            ],
            'd1_cpf_igual_ao_antigo' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term']
                ),
            ],
            'd2_cpf_vazio' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    '',
                    $primary['term']
                ),
            ],
            'e_nova_matricula_turma_livre_data_valida' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'StudentEnrollment' => [
                            'classroom_fk' => (string) $turma2,
                            'status' => '1',
                            'enrollment_date' => '20/03/2026',
                        ],
                    ]
                ),
            ],
            'f_nova_matricula_data_vazia' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'StudentEnrollment' => [
                            'classroom_fk' => (string) $turma2,
                            'status' => '1',
                            'enrollment_date' => '',
                        ],
                    ]
                ),
            ],
            'g1_nova_matricula_data_invalida_excecao' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    'Nome Gravado Antes Excecao G1',
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'StudentEnrollment' => [
                            'classroom_fk' => (string) $turma2,
                            'status' => '1',
                            'enrollment_date' => 'data-invalida',
                        ],
                    ]
                ),
            ],
            'g2_nova_matricula_data_ausente_excecao' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    'Nome Gravado Antes Excecao G2',
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'StudentEnrollment' => [
                            'classroom_fk' => (string) $turma2,
                            'status' => '1',
                        ],
                    ]
                ),
            ],
            'h_matricula_duplicada_mesma_turma' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'StudentEnrollment' => [
                            'classroom_fk' => (string) $turma1,
                            'status' => '1',
                            'enrollment_date' => '20/03/2026',
                        ],
                    ]
                ),
            ],
            'i1_vacinas_trocadas' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'Vaccine' => [
                            'vaccine_id' => [(string) $vacina2],
                        ],
                    ]
                ),
            ],
            'i2_vacinas_novas_aluno_sem_vacina' => [
                'studentId' => $noVac['id'],
                'post' => $builder->buildUpdatePost(
                    $noVac['name'],
                    $noVac['inep_id'],
                    $noVac['cpf'],
                    $noVac['term'],
                    [
                        'Vaccine' => [
                            'vaccine_id' => [(string) $vacina1],
                        ],
                    ]
                ),
            ],
            'i3_vacinas_todas_desmarcadas' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term']
                ),
            ],
            'j_ficha_invalida' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    '',
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term']
                ),
            ],
            'k_restricoes_e_transtornos_alterados' => [
                'studentId' => $primary['id'],
                'post' => $builder->buildUpdatePost(
                    $primary['name'],
                    $primary['inep_id'],
                    $primary['cpf'],
                    $primary['term'],
                    [
                        'StudentRestrictions' => [
                            'celiac' => '1',
                            'others' => 'Alergia sintetica',
                        ],
                        'StudentDisorder' => [
                            'tdah' => '1',
                            'others' => 'Observacao sintetica',
                        ],
                    ]
                ),
            ],
            'l_aluno_sem_linha_documentos' => [
                'studentId' => $noDocs['id'],
                'post' => $builder->buildUpdatePost(
                    $noDocs['name'],
                    $noDocs['inep_id'],
                    $freshCpfL,
                    'UPD00004'
                ),
            ],
        ];

        $results = [];
        foreach ($cases as $caseName => $spec) {
            $results[$caseName] = $this->runUpdateCase(
                $spec['studentId'],
                $spec['post'],
                $dataset['userId'],
                $classroomLabels,
                $vaccineLabels
            );
        }

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    /**
     * @param array<string, mixed> $postPayload
     * @param array<int, string>   $classroomLabels
     * @param array<int, string>   $vaccineLabels
     *
     * @return array<string, mixed>
     */
    private function runUpdateCase(
        int $studentId,
        array $postPayload,
        int $userId,
        array $classroomLabels,
        array $vaccineLabels
    ): array {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_student_update_case')->execute();

        try {
            $logWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableStudentController('update');
            $caughtException = null;

            try {
                $this->runTerminableAction(static function () use ($controller, $studentId): void {
                    $controller->actionUpdate($studentId);
                });
            } catch (Throwable $e) {
                $caughtException = [
                    'type' => 'exception',
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ];
            }

            $today = date('Y-m-d');
            $outcome = $caughtException ?? $this->normalizeOutcome($controller, $studentId);

            return [
                'outcome' => $outcome,
                'flashes' => $this->getRecordedFlashes(),
                'state' => $this->collectStudentState($studentId, $logWatermark, $userId, $classroomLabels, $vaccineLabels, $today),
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_student_update_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_student_update_case')->execute();
        }
    }

    /**
     * @param array<int, string> $classroomLabels
     * @param array<int, string> $vaccineLabels
     *
     * @return array<string, mixed>
     */
    private function collectStudentState(
        int $studentId,
        int $logWatermark,
        int $userId,
        array $classroomLabels,
        array $vaccineLabels,
        string $today
    ): array {
        $db = $this->db();
        $symbolicStudent = '<student>';

        /** @var array<string, mixed>|false $ident */
        $ident = $db->createCommand(
            'SELECT id, school_inep_id_fk, inep_id, name, birthday, sex, color_race, filiation, filiation_1, '
            . 'nationality, edcenso_nation_fk, deficiency, send_year, id_indigenous_people, last_change '
            . 'FROM student_identification WHERE id = :id'
        )->queryRow(true, [':id' => $studentId]);

        $normalizedIdent = $ident === false ? null : [
            'id' => $symbolicStudent,
            'school_inep_id_fk' => (string) $ident['school_inep_id_fk'],
            'inep_id' => $ident['inep_id'] !== null ? (string) $ident['inep_id'] : null,
            'name' => (string) $ident['name'],
            'birthday' => (string) $ident['birthday'],
            'sex' => (int) $ident['sex'],
            'color_race' => (int) $ident['color_race'],
            'filiation' => (int) $ident['filiation'],
            'filiation_1' => $ident['filiation_1'] !== null ? (string) $ident['filiation_1'] : null,
            'nationality' => (int) $ident['nationality'],
            'edcenso_nation_fk' => (int) $ident['edcenso_nation_fk'],
            'deficiency' => (int) $ident['deficiency'],
            'send_year' => (int) $ident['send_year'],
            'id_indigenous_people' => $ident['id_indigenous_people'],
            'last_change' => $ident['last_change'] !== null ? '<last_change>' : null,
        ];

        /** @var array<string, mixed>|false $doc */
        $doc = $db->createCommand(
            'SELECT id, school_inep_id_fk, student_fk, residence_zone, cpf, civil_certification_term_number '
            . 'FROM student_documents_and_address WHERE id = :id'
        )->queryRow(true, [':id' => $studentId]);

        $normalizedDoc = $doc === false ? null : [
            'id' => $symbolicStudent,
            'school_inep_id_fk' => (string) $doc['school_inep_id_fk'],
            'student_fk' => $doc['student_fk'] !== null
                ? ((int) $doc['student_fk'] === $studentId ? $symbolicStudent : (string) $doc['student_fk'])
                : null,
            'residence_zone' => (int) $doc['residence_zone'],
            'cpf' => $doc['cpf'] !== null ? (string) $doc['cpf'] : null,
            'civil_certification_term_number' => $doc['civil_certification_term_number'] !== null
                ? (string) $doc['civil_certification_term_number']
                : null,
        ];

        /** @var array<string, mixed>|false $restriction */
        $restriction = $db->createCommand(
            'SELECT celiac, diabetes, hypertension, iron_deficiency_anemia, sickle_cell_anemia, '
            . 'lactose_intolerance, malnutrition, obesity, others '
            . 'FROM student_restrictions WHERE student_fk = :id ORDER BY id ASC LIMIT 1'
        )->queryRow(true, [':id' => $studentId]);

        $normalizedRestriction = $restriction === false ? null : [
            'celiac' => (int) $restriction['celiac'],
            'diabetes' => (int) $restriction['diabetes'],
            'hypertension' => (int) $restriction['hypertension'],
            'iron_deficiency_anemia' => (int) $restriction['iron_deficiency_anemia'],
            'sickle_cell_anemia' => (int) $restriction['sickle_cell_anemia'],
            'lactose_intolerance' => (int) $restriction['lactose_intolerance'],
            'malnutrition' => (int) $restriction['malnutrition'],
            'obesity' => (int) $restriction['obesity'],
            'others' => $restriction['others'] !== null ? (string) $restriction['others'] : null,
        ];

        /** @var array<string, mixed>|false $disorder */
        $disorder = $db->createCommand(
            'SELECT tdah, depressao, tab, toc, tag, tod, tcne, others '
            . 'FROM student_disorder WHERE student_fk = :id ORDER BY id ASC LIMIT 1'
        )->queryRow(true, [':id' => $studentId]);

        $normalizedDisorder = $disorder === false ? null : [
            'tdah' => (int) $disorder['tdah'],
            'depressao' => (int) $disorder['depressao'],
            'tab' => (int) $disorder['tab'],
            'toc' => (int) $disorder['toc'],
            'tag' => (int) $disorder['tag'],
            'tod' => (int) $disorder['tod'],
            'tcne' => (int) $disorder['tcne'],
            'others' => $disorder['others'] !== null ? (string) $disorder['others'] : null,
        ];

        /** @var list<array<string, mixed>> $enrollments */
        $enrollments = $db->createCommand(
            'SELECT school_inep_id_fk, classroom_fk, status, create_date, enrollment_date, daily_order '
            . 'FROM student_enrollment WHERE student_fk = :id ORDER BY id ASC'
        )->queryAll(true, [':id' => $studentId]);

        $normalizedEnrollments = [];
        foreach ($enrollments as $row) {
            $classFk = (int) $row['classroom_fk'];
            $createDate = $row['create_date'] !== null ? (string) $row['create_date'] : null;
            $enrollDate = $row['enrollment_date'] !== null ? (string) $row['enrollment_date'] : null;

            $normalizedEnrollments[] = [
                'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                'classroom_fk' => $classroomLabels[$classFk] ?? sprintf('<unknown_classroom_%d>', $classFk),
                'status' => $row['status'] !== null ? (int) $row['status'] : null,
                'create_date' => ($createDate === $today || $createDate === $today . ' 00:00:00') ? '<create_date>' : $createDate,
                'enrollment_date' => ($enrollDate === $today || $enrollDate === $today . ' 00:00:00') ? '<hoje>' : $enrollDate,
                'daily_order' => $row['daily_order'] !== null ? (int) $row['daily_order'] : null,
            ];
        }

        /** @var list<array<string, mixed>> $vaccines */
        $vaccines = $db->createCommand(
            'SELECT vaccine_id FROM student_vaccine WHERE student_id = :id ORDER BY vaccine_id ASC'
        )->queryAll(true, [':id' => $studentId]);

        $normalizedVaccines = [];
        foreach ($vaccines as $row) {
            $vacId = (int) $row['vaccine_id'];
            $normalizedVaccines[] = $vaccineLabels[$vacId] ?? sprintf('<unknown_vaccine_%d>', $vacId);
        }

        /** @var list<array<string, mixed>> $logs */
        $logs = $db->createCommand(
            'SELECT reference, reference_ids, crud, date, additional_info, school_fk, user_fk '
            . 'FROM log WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $logWatermark]);

        $normalizedLogs = [];
        foreach ($logs as $row) {
            $refId = (int) $row['reference_ids'];
            $logUser = (int) $row['user_fk'];
            $normalizedLogs[] = [
                'reference' => (string) $row['reference'],
                'reference_ids' => $refId === $studentId ? $symbolicStudent : (string) $row['reference_ids'],
                'crud' => (string) $row['crud'],
                'date' => $row['date'] !== null ? '<timestamp>' : null,
                'additional_info' => $row['additional_info'] !== null ? (string) $row['additional_info'] : null,
                'school_fk' => (string) $row['school_fk'],
                'user_fk' => $logUser === $userId ? '<user_id>' : $logUser,
            ];
        }

        return [
            'student_identification' => $normalizedIdent,
            'student_documents_and_address' => $normalizedDoc,
            'student_restrictions' => $normalizedRestriction,
            'student_disorder' => $normalizedDisorder,
            'student_enrollment' => $normalizedEnrollments,
            'student_vaccine' => $normalizedVaccines,
            'new_logs' => $normalizedLogs,
        ];
    }

    /** @return array<string, mixed> */
    private function normalizeOutcome(TestableStudentController $controller, int $studentId): array
    {
        if ($controller->lastRedirect !== null) {
            $url = $controller->lastRedirect['url'];
            if (is_array($url) && isset($url['id']) && (int) $url['id'] === $studentId) {
                $url['id'] = '<student>';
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
