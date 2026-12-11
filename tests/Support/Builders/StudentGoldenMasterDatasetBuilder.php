<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;
use Faker\Generator;
use RuntimeException;

use function array_replace_recursive;
use function sprintf;

/**
 * Builder deterministico do dataset anonimizado dos golden masters do modulo `student` (R4-STUDENT-04 a 09).
 *
 * Usa Faker pt_BR com semente fixa (`SEED`) mais `CustomProvider`, sem `ClassroomDataBuilder`
 * (cujo nome e horarios ignoram a semente). Nenhum dado real entra no dataset; todas as insercoes
 * ocorrem dentro da transacao aberta pelo `IntegrationTestCase` e sao desfeitas no `tearDown()`.
 */
final class StudentGoldenMasterDatasetBuilder
{
    public const int SEED = 20260404;
    public const int SCHOOL_YEAR = 2026;
    public const string SCHOOL_INEP_ID = '99000004';
    public const int STAGE_EF_1_ANO = 14;
    public const int NATION_BRASIL = 76;

    private readonly Generator $faker;

    private ?int $userId = null;

    /** @var array<string, int> rotulo => id */
    private array $classroomIds = [];

    /** @var array<string, int> rotulo => id */
    private array $vaccineIds = [];

    private int $studentSeq = 0;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->faker = FakerFactory::create(self::SEED);
    }

    /**
     * Semeia escola, usuario de log, duas turmas do ano letivo e duas vacinas sinteticas.
     *
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     classrooms: array<string, int>,
     *     vaccines: array<string, int>
     * }
     */
    public function seedBase(): array
    {
        $this->seedClassroomStatus();
        $this->seedSchool();
        $this->seedUser();
        $this->seedClassrooms();
        $this->seedVaccines();

        return [
            'schoolInepId' => self::SCHOOL_INEP_ID,
            'schoolYear' => self::SCHOOL_YEAR,
            'userId' => (int) $this->userId,
            'classrooms' => $this->classroomIds,
            'vaccines' => $this->vaccineIds,
        ];
    }

    /**
     * Gera um CPF valido de 11 digitos de forma deterministica a partir da semente do builder.
     */
    public function nextValidCpf(): string
    {
        /** @var string $cpf */
        $cpf = $this->faker->cpf(false);

        return $cpf;
    }

    /**
     * Monta o payload `$_POST` minimo valido dos quatro grupos obrigatorios do formulario de aluno.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public function buildValidRegistrationPost(string $caseLabel, array $overrides = []): array
    {
        $this->studentSeq++;
        $inepId = sprintf('9904%08d', $this->studentSeq);
        $cpf = $this->nextValidCpf();

        $base = [
            'StudentIdentification' => [
                'school_inep_id_fk' => self::SCHOOL_INEP_ID,
                'inep_id' => $inepId,
                'name' => sprintf('Aluno GM %s', $caseLabel),
                'birthday' => '15/05/2018',
                'sex' => '1',
                'color_race' => '3',
                'filiation' => '1',
                'filiation_1' => sprintf('Mae GM %s', $caseLabel),
                'nationality' => '1',
                'edcenso_nation_fk' => (string) self::NATION_BRASIL,
                'deficiency' => '0',
                'send_year' => (string) self::SCHOOL_YEAR,
                'id_indigenous_people' => '',
            ],
            'StudentDocumentsAndAddress' => [
                'school_inep_id_fk' => self::SCHOOL_INEP_ID,
                'residence_zone' => '1',
                'cpf' => $cpf,
                'civil_certification_term_number' => sprintf('TERM%04d', $this->studentSeq),
            ],
            'StudentRestrictions' => [
                'celiac' => '0',
                'diabetes' => '0',
                'hypertension' => '0',
                'iron_deficiency_anemia' => '0',
                'sickle_cell_anemia' => '0',
                'lactose_intolerance' => '0',
                'malnutrition' => '0',
                'obesity' => '0',
                'others' => '',
            ],
            'StudentDisorder' => [
                'tdah' => '0',
                'depressao' => '0',
                'tab' => '0',
                'toc' => '0',
                'tag' => '0',
                'tod' => '0',
                'tcne' => '0',
                'others' => '',
            ],
        ];

        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive($base, $overrides);

        return $merged;
    }

    /**
     * Insere um aluno minimo diretamente no banco (para cenarios de duplicidade, update, transferencia etc.).
     *
     * @param array<string, mixed> $identificationOverrides
     * @param array<string, mixed> $documentsOverrides
     */
    public function insertExistingStudent(
        string $name,
        array $identificationOverrides = [],
        array $documentsOverrides = []
    ): int {
        $this->studentSeq++;

        $identification = $identificationOverrides + [
            'school_inep_id_fk' => self::SCHOOL_INEP_ID,
            'inep_id' => sprintf('9904%08d', $this->studentSeq),
            'name' => $name,
            'birthday' => '10/04/2017',
            'sex' => 1,
            'color_race' => 3,
            'filiation' => 1,
            'filiation_1' => 'Mae Preexistente GM',
            'nationality' => 1,
            'edcenso_nation_fk' => self::NATION_BRASIL,
            'deficiency' => 0,
            'send_year' => self::SCHOOL_YEAR,
        ];

        $this->db->createCommand()->insert('student_identification', $identification);
        $studentId = (int) $this->db->getLastInsertID();

        $documents = $documentsOverrides + [
            'id' => $studentId,
            'school_inep_id_fk' => self::SCHOOL_INEP_ID,
            'student_fk' => (string) $identification['inep_id'],
            'residence_zone' => 1,
            'cpf' => $this->nextValidCpf(),
            'civil_certification_term_number' => sprintf('PREV%04d', $this->studentSeq),
        ];

        $this->db->createCommand()->insert('student_documents_and_address', $documents);

        return $studentId;
    }

    private function seedClassroomStatus(): void
    {
        $exists = (int) $this->db->createCommand('SELECT COUNT(*) FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === 0) {
            $this->db->createCommand()->insert('classroom_status', [
                'id' => 2,
                'name' => 'ATIVA',
            ]);
        }
    }

    private function seedSchool(): void
    {
        /** @var array{id: string|int, edcenso_city_fk: string|int}|false $district */
        $district = $this->db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district ORDER BY id LIMIT 1')->queryRow();
        if ($district === false) {
            throw new RuntimeException('Tabela de referencia edcenso_district esta vazia.');
        }

        $ufId = (int) $this->db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        $this->db->createCommand()->insert('school_identification', [
            'inep_id' => self::SCHOOL_INEP_ID,
            'name' => 'Escola Sintetica Golden Master Alunos',
            'cep' => '49000000',
            'address' => 'Rua Sintetica, 400',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function seedUser(): void
    {
        $this->db->createCommand()->insert('users', [
            'name' => 'Usuario Sintetico Golden Master Student',
            'username' => 'gm.student',
            'active' => 1,
        ]);
        $this->userId = (int) $this->db->getLastInsertID();
    }

    private function seedClassrooms(): void
    {
        $definitions = [
            'turma-1' => ['name' => 'Turma GM Student 1A', 'capacity' => 30],
            'turma-2' => ['name' => 'Turma GM Student 1B', 'capacity' => 1],
        ];

        foreach ($definitions as $label => $def) {
            $this->db->createCommand()->insert('classroom', [
                'school_inep_fk' => self::SCHOOL_INEP_ID,
                'name' => $def['name'],
                'initial_hour' => '07',
                'initial_minute' => '30',
                'final_hour' => '11',
                'final_minute' => '30',
                'week_days_sunday' => 0,
                'week_days_monday' => 1,
                'week_days_tuesday' => 1,
                'week_days_wednesday' => 1,
                'week_days_thursday' => 1,
                'week_days_friday' => 1,
                'week_days_saturday' => 0,
                'assistance_type' => 0,
                'edcenso_stage_vs_modality_fk' => (string) self::STAGE_EF_1_ANO,
                'school_year' => self::SCHOOL_YEAR,
                'pedagogical_mediation_type' => 1,
                'modality' => 1,
                'capacity' => $def['capacity'],
            ]);
            $this->classroomIds[$label] = (int) $this->db->getLastInsertID();
        }
    }

    private function seedVaccines(): void
    {
        $definitions = [
            'vacina-1' => ['name' => 'Vacina Sintetica GM A', 'code' => 'GMA'],
            'vacina-2' => ['name' => 'Vacina Sintetica GM B', 'code' => 'GMB'],
        ];

        foreach ($definitions as $label => $def) {
            $this->db->createCommand()->insert('vaccine', [
                'name' => $def['name'],
                'code' => $def['code'],
                'description' => 'Vacina sintetica para testes golden master',
            ]);
            $this->vaccineIds[$label] = (int) $this->db->getLastInsertID();
        }
    }
}
