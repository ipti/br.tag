<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

use Tag\Grades\Infrastructure\Yii\ClassroomClosureRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\BusinessRuleException;

/**
 * Service de aplicação responsável pelo fechamento de turma(s) (`DefaultController::actionClassClosure`).
 *
 * Preserva integralmente o comportamento atual:
 * - escola e ano vêm do `UserContext` (sem leitura direta da sessão do framework);
 * - `classroomId === null`: até 10 turmas abertas não-AEE da escola e ano da sessão;
 * - `classroomId !== null`: apenas aquela turma da escola da sessão (sem filtro de ano/AEE/fechamento);
 * - turmas multietapa são ignoradas e permanecem com `is_closed = 0`;
 * - para cada disciplina da matriz (`ed.id < 100`), executa `calculateGradeResults` → `forClassroomStage`
 *   → recálculo por matrícula via `RecalculateFinalMediaService::recalculateForRule()`;
 * - grava `is_closed = 1` ao final de cada turma não multietapa, sem transação.
 */
final class CloseClassroomService
{
    public function __construct(
        private readonly ClassroomClosureRepository $closureRepository,
        private readonly GradeRulesRepository $rulesRepository,
        private readonly RecalculateFinalMediaService $recalculateService,
    ) {
    }

    public function handle(CloseClassroomInput $input, UserContext $user): CloseClassroomResult
    {
        if ($user->school === null || $user->school === '') {
            throw new BusinessRuleException('Escola não selecionada na sessão.');
        }

        if ($user->year === null) {
            throw new BusinessRuleException('Ano letivo não selecionado na sessão.');
        }

        $classrooms = $this->closureRepository->findClassroomsToClose(
            $user->school,
            $user->year,
            $input->classroomId,
        );

        $closedIds = [];
        $skippedMultistageIds = [];

        // Sem transação de propósito (R2-GRADES-07 Passo 4): preserva o comportamento atual.
        foreach ($classrooms as $classroom) {
            if ($classroom->isMultiStage) {
                $skippedMultistageIds[] = $classroom->classroomId;
                continue;
            }

            $disciplineIds = $this->closureRepository->findCurricularDisciplineIds(
                $classroom->classroomStageId,
                $user->year,
            );

            foreach ($disciplineIds as $disciplineId) {
                $this->closureRepository->calculateGradeResults(
                    $classroom->classroomId,
                    $disciplineId,
                    $classroom->classroomStageId,
                );

                $rule = $this->rulesRepository->forClassroomStage(
                    $classroom->classroomId,
                    $classroom->classroomStageId,
                );

                if ($rule !== null) {
                    $this->recalculateService->recalculateForRule(
                        $classroom,
                        $rule,
                        $classroom->classroomStageId,
                        $disciplineId,
                        false,
                    );
                }
            }

            $this->closureRepository->markClosed($classroom->classroomId);
            $closedIds[] = $classroom->classroomId;
        }

        return new CloseClassroomResult(
            closedClassroomIds: $closedIds,
            skippedMultistageIds: $skippedMultistageIds,
        );
    }
}
