<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

use function array_flip;

/**
 * Politica pura de selecao dos `course_class_fk` a inserir em uma aula do quadro de horario.
 *
 * Preserva explicitamente os dois modos do legado:
 * - tela mensal (`skipAlreadyLinked = true`): ignora conteudos ja vinculados a aula (de qualquer dono)
 *   e evita duplicatas no mesmo lote;
 * - tela do dia do professor (`skipAlreadyLinked = false`): insere toda a lista recebida,
 *   preservando a duplicacao do legado (issue #1399).
 */
final class ClassContentPlan
{
    /**
     * @param list<int> $requestedIds
     * @param list<int> $alreadyLinkedIds
     * @return list<int>
     */
    public function resolveCourseClassIdsToInsert(
        array $requestedIds,
        array $alreadyLinkedIds,
        bool $skipAlreadyLinked,
    ): array {
        if (!$skipAlreadyLinked) {
            return $requestedIds;
        }

        $linked = array_flip($alreadyLinkedIds);
        $toInsert = [];

        foreach ($requestedIds as $courseClassId) {
            if (isset($linked[$courseClassId])) {
                continue;
            }
            $linked[$courseClassId] = true;
            $toInsert[] = $courseClassId;
        }

        return $toInsert;
    }
}
