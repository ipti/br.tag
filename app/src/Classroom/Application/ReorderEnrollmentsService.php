<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\DailyOrderPolicy;
use Tag\Classroom\Infrastructure\Yii\EnrollmentOrderRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;

use function array_keys;
use function array_unique;
use function array_values;

/**
 * Ordem diária das matrículas da turma, extraída de `DefaultController::actionUpdateDailyOrder` (ordem alfabética) e
 * `actionChangeEnrollments` (ordem escolhida na tela) (R4-CLASSROOM-15).
 *
 * Valida TUDO antes de gravar a primeira linha (SEC-4: 404 de id inexistente, 403 de matrículas de mais de uma turma e 404
 * de turma de outra escola, nessa ordem) e grava as posições dentro de `TransactionManager::transactional`: se uma
 * gravação falhar no meio, nenhuma posição do lote fica gravada (decisão do usuário em 2026-12-11, issue #1459; o legado
 * ignorava o retorno do `save()`).
 *
 * A ordem alfabética é a do português do Brasil e dá posições distintas a nomes iguais (issues #1457 e #1458); a ordem
 * escolhida na tela não mudou.
 */
final class ReorderEnrollmentsService
{
    public function __construct(
        private readonly EnrollmentOrderRepository $enrollments,
        private readonly TransactionManager $transactions,
    ) {
    }

    /**
     * @throws NotFoundException     alguma matrícula não existe, ou a turma não é da escola da sessão
     * @throws AccessDeniedException as matrículas são de mais de uma turma
     * @throws BusinessRuleException a gravação de uma matrícula foi recusada (o lote inteiro é desfeito)
     */
    public function handle(ReorderEnrollmentsInput $input, UserContext $user): ReorderEnrollmentsResult
    {
        if ($input->ids === []) {
            return new ReorderEnrollmentsResult([]);
        }

        $found = $this->enrollments->enrollmentsOf(
            array_values(array_unique($input->ids)),
            $user->school,
        );

        $classroomByEnrollment = [];
        $namesByEnrollment = [];
        foreach ($found as $id => $enrollment) {
            $classroomByEnrollment[$id] = $enrollment['classroom'];
            $namesByEnrollment[$id] = $enrollment['name'];
        }

        $classroomId = DailyOrderPolicy::classroomOf($input->ids, $classroomByEnrollment);

        // A turma é da escola da sessão: outra escola é 404 (não revela que existe), como o `loadClassroomOfSession` do legado.
        $school = $this->enrollments->schoolOfClassroom($classroomId);
        if ($school === null || $school !== (string) $user->school) {
            throw new NotFoundException('Turma não encontrada.');
        }

        $positions = $input->mode === ReorderEnrollmentsInput::ALPHABETICAL
            ? DailyOrderPolicy::alphabetical($namesByEnrollment)
            : DailyOrderPolicy::explicit($input->ids, array_keys($namesByEnrollment));

        $this->transactions->transactional(function () use ($positions): void {
            foreach ($positions as $enrollmentId => $position) {
                if (!$this->enrollments->updateDailyOrder($enrollmentId, $position)) {
                    throw new BusinessRuleException('A matrícula ' . $enrollmentId . ' não pôde ser gravada.');
                }
            }
        });

        $items = [];
        foreach ($positions as $enrollmentId => $position) {
            $items[] = ['id' => $enrollmentId, 'name' => $namesByEnrollment[$enrollmentId], 'daily_order' => $position];
        }

        return new ReorderEnrollmentsResult($items);
    }
}
