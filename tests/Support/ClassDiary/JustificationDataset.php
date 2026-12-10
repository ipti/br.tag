<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CDbConnection;

/**
 * Dataset complementar de justificativa de falta e observacao do aluno (R4-CLASSDIARY-08).
 *
 * Reutiliza `ClassDiaryDatasetBuilder` (R4-CLASSDIARY-06) sem altera-lo, acrescentando:
 * - faltas previas (sem justificativa e com justificativa anterior) em etapa menor e maior;
 * - aula indisponivel (`unavailable = 1`) na etapa menor com falta associada (para caracterizar o bug d);
 * - aluno sem falta (`outro_status`) para caracterizar o Error em `class_faults === null`.
 */
final class JustificationDataset
{
    public function __construct(private readonly CDbConnection $db)
    {
    }

    /**
     * @return array{
     *     base: array{
     *         schoolInepId: string,
     *         otherSchoolInepId: string,
     *         schoolYear: int,
     *         userId: int,
     *         instructorId: int,
     *         calendarId: int,
     *         minorClassroomId: int,
     *         majorClassroomId: int,
     *         otherSchoolClassroomId: int,
     *         students: array<string, array{id: int, name: string}>,
     *         schedules: array<string, int>
     *     },
     *     minorUnavailableScheduleId: int
     * }
     */
    public function build(): array
    {
        $baseBuilder = new ClassDiaryDatasetBuilder($this->db);
        $base = $baseBuilder->build();

        // Aula indisponivel no mesmo dia 10/03/2020 (schedule 3, unavailable = 1) na etapa menor
        $minorUnavailableScheduleId = $baseBuilder->addSchedule(
            $base['minorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            3,
            1,
        );

        $studentNoJust = $base['students']['matriculado_antes']['id'];
        $studentWithJust = $base['students']['transferido_depois']['id'];

        // Etapa menor: faltas nas aulas 1, 2 e na aula indisponivel 3
        $this->insertFault($base['schedules']['minor_d1_s1'], $studentNoJust, null);
        $this->insertFault($base['schedules']['minor_d1_s2'], $studentNoJust, null);
        $this->insertFault($minorUnavailableScheduleId, $studentNoJust, null);

        $this->insertFault($base['schedules']['minor_d1_s1'], $studentWithJust, 'Justificativa anterior');
        $this->insertFault($base['schedules']['minor_d1_s2'], $studentWithJust, 'Justificativa anterior');
        $this->insertFault($minorUnavailableScheduleId, $studentWithJust, 'Justificativa anterior');

        // Etapa maior: faltas na aula 1
        $this->insertFault($base['schedules']['major_d1_s1'], $studentNoJust, null);
        $this->insertFault($base['schedules']['major_d1_s1'], $studentWithJust, 'Justificativa anterior');

        return [
            'base' => $base,
            'minorUnavailableScheduleId' => $minorUnavailableScheduleId,
        ];
    }

    public function insertClassDiary(int $scheduleId, int $studentId, string $diary): void
    {
        $this->db->createCommand()->insert('class_diaries', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentId,
            'diary' => $diary,
        ]);
    }

    private function insertFault(int $scheduleId, int $studentId, ?string $justification): void
    {
        $this->db->createCommand()->insert('class_faults', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentId,
            'justification' => $justification,
        ]);
    }
}
