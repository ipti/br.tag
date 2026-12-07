<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom;

use Tag\Classroom\Application\ListMyClassroomsInput;
use Tag\Classroom\Application\ListMyClassroomsService;
use Tag\Classroom\Domain\ClassroomSummary;
use Tag\Classroom\Infrastructure\Yii\ClassroomQuery;
use Tag\Shared\Auth\UserContext;
use Tag\Tests\Support\IntegrationTestCase;

use function array_map;
use function gmdate;
use function password_hash;

use const PASSWORD_BCRYPT;

/**
 * Integração de `ListMyClassroomsService` + `ClassroomQuery` no MySQL de teste (R4-API-02):
 * - professor 1 (2 turmas na escola A/2026, uma delas com 2 linhas em `instructor_teaching_data` para validar `DISTINCT`);
 * - professor 2 (1 turma na escola A/2026);
 * - gestor (vê todas as 3 turmas da escola A/2026);
 * - turma de outra escola (escola B/2026) e turma de outro ano (escola A/2025) nunca aparecem.
 */
final class ListMyClassroomsIntegrationTest extends IntegrationTestCase
{
    private const string SCHOOL_A = '28992101';

    private const string SCHOOL_B = '28992102';

    public function testInstructorSeesOnlyDistinctOwnClassroomsAndManagerSeesAllForSchoolAndYear(): void
    {
        $db = $this->db();
        $stageId = (string) $db->createCommand('SELECT id FROM edcenso_stage_vs_modality LIMIT 1')->queryScalar();
        $nationId = (int) $db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();

        $this->ensureClassroomStatus();
        $this->ensureSchool(self::SCHOOL_A, 'Escola Turmas A');
        $this->ensureSchool(self::SCHOOL_B, 'Escola Turmas B');

        $prof1UserId = $this->createUser('r4_api02_prof1');
        $prof2UserId = $this->createUser('r4_api02_prof2');
        $managerUserId = $this->createUser('r4_api02_gestor');

        $prof1Id = $this->createInstructor($prof1UserId, self::SCHOOL_A, 'Prof Um', $nationId);
        $prof2Id = $this->createInstructor($prof2UserId, self::SCHOOL_A, 'Prof Dois', $nationId);

        $c1 = $this->createClassroom(self::SCHOOL_A, 2026, 'Turma A - 1o Ano', $stageId, 'M');
        $c2 = $this->createClassroom(self::SCHOOL_A, 2026, 'Turma B - 2o Ano', $stageId, 'T');
        $c3 = $this->createClassroom(self::SCHOOL_A, 2026, 'Turma C - 3o Ano', $stageId, null);
        $otherSchool = $this->createClassroom(self::SCHOOL_B, 2026, 'Turma Outra Escola', $stageId, 'M');
        $otherYear = $this->createClassroom(self::SCHOOL_A, 2025, 'Turma Outro Ano', $stageId, 'M');

        // Professor 1 com DUAS linhas de ensino na mesma turma `c1` (prova de DISTINCT), mais `c2`, outra escola e outro ano.
        $this->linkTeachingData($prof1Id, $c1, self::SCHOOL_A, 1);
        $this->linkTeachingData($prof1Id, $c1, self::SCHOOL_A, 2);
        $this->linkTeachingData($prof1Id, $c2, self::SCHOOL_A, 1);
        $this->linkTeachingData($prof1Id, $otherSchool, self::SCHOOL_B, 1);
        $this->linkTeachingData($prof1Id, $otherYear, self::SCHOOL_A, 1);

        // Professor 2 leciona apenas `c3`.
        $this->linkTeachingData($prof2Id, $c3, self::SCHOOL_A, 1);

        $service = new ListMyClassroomsService(new ClassroomQuery($db));

        $prof1Result = $service->handle(
            new ListMyClassroomsInput($prof1UserId, ['instructor'], self::SCHOOL_A, 2026),
            new UserContext($prof1UserId, false, self::SCHOOL_A, 2026, ['instructor'], ['app:user']),
        );
        self::assertSame(
            [$c1, $c2],
            array_map(static fn (ClassroomSummary $item): int => $item->id, $prof1Result->items),
            'Professor 1 deve receber exatamente suas 2 turmas da escola A/2026, sem duplicar c1.',
        );
        self::assertSame('Turma A - 1o Ano', $prof1Result->items[0]->name);
        self::assertSame($stageId, $prof1Result->items[0]->edcensoStageVsModalityFk);
        self::assertSame('M', $prof1Result->items[0]->turn);

        $prof2Result = $service->handle(
            new ListMyClassroomsInput($prof2UserId, ['instructor'], self::SCHOOL_A, 2026),
            new UserContext($prof2UserId, false, self::SCHOOL_A, 2026, ['instructor'], ['app:user']),
        );
        self::assertSame(
            [$c3],
            array_map(static fn (ClassroomSummary $item): int => $item->id, $prof2Result->items),
        );
        self::assertNull($prof2Result->items[0]->turn);

        $managerResult = $service->handle(
            new ListMyClassroomsInput($managerUserId, ['manager'], self::SCHOOL_A, 2026),
            new UserContext($managerUserId, false, self::SCHOOL_A, 2026, ['manager'], ['app:user']),
        );
        self::assertSame(
            [$c1, $c2, $c3],
            array_map(static fn (ClassroomSummary $item): int => $item->id, $managerResult->items),
            'Gestor deve ver todas as 3 turmas da escola A/2026, sem turmas de outra escola ou outro ano.',
        );
    }

    private function createUser(string $username): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $db = $this->db();
        $db->createCommand()->insert('users', [
            'name' => 'Usuario ' . $username,
            'username' => $username,
            'password' => password_hash('segredo', PASSWORD_BCRYPT, ['cost' => 4]),
            'active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $db->getLastInsertID();
    }

    private function createInstructor(int $userId, string $schoolInep, string $name, int $nationId): int
    {
        $db = $this->db();
        $db->createCommand()->insert('instructor_identification', [
            'school_inep_id_fk' => $schoolInep,
            'name' => $name,
            'birthday_date' => '01/01/1990',
            'sex' => 1,
            'color_race' => 1,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'users_fk' => $userId,
        ]);

        return (int) $db->getLastInsertID();
    }

    private function createClassroom(string $schoolInep, int $year, string $name, string $stageId, ?string $turn): int
    {
        $db = $this->db();
        $db->createCommand()->insert('classroom', [
            'school_inep_fk' => $schoolInep,
            'name' => $name,
            'initial_hour' => '07',
            'initial_minute' => '00',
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
            'edcenso_stage_vs_modality_fk' => $stageId,
            'school_year' => $year,
            'turn' => $turn,
        ]);

        return (int) $db->getLastInsertID();
    }

    private function linkTeachingData(int $instructorId, int $classroomId, string $schoolInep, int $role): void
    {
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $schoolInep,
            'instructor_fk' => $instructorId,
            'classroom_id_fk' => $classroomId,
            'role' => $role,
        ]);
    }

    private function ensureClassroomStatus(): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === false) {
            $db->createCommand()->insert('classroom_status', ['id' => 2, 'name' => 'Ativa']);
        }
    }

    private function ensureSchool(string $inep, string $name): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM school_identification WHERE inep_id = :inep')->queryScalar([':inep' => $inep]);
        if ($exists !== false) {
            return;
        }

        $district = $db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        self::assertIsArray($district);
        $ufId = $db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')->queryScalar([':id' => $district['edcenso_city_fk']]);

        $db->createCommand()->insert('school_identification', [
            'inep_id' => $inep,
            'name' => $name,
            'cep' => '49000000',
            'address' => 'Rua Turmas, 10',
            'edcenso_uf_fk' => (int) $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
            'situation' => '1',
        ]);
    }
}
