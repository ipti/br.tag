<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;

use function array_flip;
use function array_keys;
use function array_unique;
use function array_values;
use function count;
use function mb_strtolower;
use function preg_replace;
use function preg_split;
use function strcmp;
use function strtr;
use function trim;
use function usort;

use const PREG_SPLIT_NO_EMPTY;

/**
 * A ordem diária das matrículas de uma turma (R4-CLASSROOM-15, extraído de `actionUpdateDailyOrder` e
 * `actionChangeEnrollments`). Regra pura: não lê nem grava nada.
 *
 * Duas variantes, que devolvem sempre `id da matrícula => daily_order` (1, 2, 3... sem repetir posição) na ordem final:
 * - `alphabetical`: pelo nome do aluno, na ordem do português do Brasil (sem diferenciar acento nem caixa). Corrige o
 *   legado, que usava `sort()` (ordem de bytes: maiúscula antes de minúscula e acento por último, issues #1457 e #1458)
 *   e dava a mesma posição a nomes iguais (a segunda posição era pulada). Nomes que empatam na ordenação ficam na ordem
 *   do id da matrícula, o que torna o resultado determinístico.
 * - `explicit`: pela ordem escolhida na tela (a lista de ids postada). Não muda em relação ao legado.
 */
final class DailyOrderPolicy
{
    /**
     * Letras sem acento e as letras acentuadas que a ordenação trata como a mesma letra (como a collation `ai_ci` do MySQL).
     */
    private const array ACCENTED_LETTERS = [
        'a' => 'ÀÁÂÃÄÅàáâãäåĀāĂăĄą',
        'c' => 'ÇçĆćČč',
        'd' => 'ĎďĐđ',
        'e' => 'ÈÉÊËèéêëĒēĘęĚě',
        'g' => 'Ğğ',
        'i' => 'ÌÍÎÏìíîïĪīİı',
        'l' => 'Łł',
        'n' => 'ÑñŃńŇň',
        'o' => 'ÒÓÔÕÖØòóôõöøŌōŐő',
        'r' => 'Řř',
        's' => 'ŠšŚśŞş',
        't' => 'ŤťŢţ',
        'u' => 'ÙÚÛÜùúûüŪūŮůŰű',
        'y' => 'Ýýÿ',
        'z' => 'ŽžŹźŻż',
    ];

    /**
     * @param array<int, string> $namesById nome do aluno de cada matrícula (chave = id da matrícula)
     *
     * @return array<int, int> id da matrícula => daily_order (1 a N), na ordem alfabética
     */
    public static function alphabetical(array $namesById): array
    {
        $keys = [];
        foreach ($namesById as $id => $name) {
            $keys[$id] = self::collationKey($name);
        }

        $ids = array_keys($namesById);
        usort($ids, static function (int $a, int $b) use ($keys): int {
            $byName = strcmp($keys[$a], $keys[$b]);

            return $byName !== 0 ? $byName : $a <=> $b;
        });

        $positions = [];
        foreach ($ids as $index => $id) {
            $positions[$id] = $index + 1;
        }

        return $positions;
    }

    /**
     * @param list<int> $ids    ids na ordem escolhida na tela (podem se repetir; vale a primeira posição de cada id)
     * @param list<int> $loaded ids das matrículas que existem (as que a lista pediu e foram carregadas)
     *
     * @return array<int, int> id da matrícula => daily_order (1 a N), na ordem da lista; só entram ids carregados
     */
    public static function explicit(array $ids, array $loaded): array
    {
        $isLoaded = array_flip($loaded);

        $positions = [];
        foreach ($ids as $id) {
            if (isset($isLoaded[$id]) && !isset($positions[$id])) {
                $positions[$id] = count($positions) + 1;
            }
        }

        // Matrícula carregada que a lista não cita (não acontece depois da política; fica no fim, na ordem em que veio).
        foreach ($loaded as $id) {
            if (!isset($positions[$id])) {
                $positions[$id] = count($positions) + 1;
            }
        }

        return $positions;
    }

    /**
     * A turma única de uma lista de matrículas (SEC-4): id inexistente = 404 (conferido primeiro) e matrículas de mais de
     * uma turma = 403. Se a escola dessa turma é a da sessão, quem confere é o service.
     *
     * @param list<int>       $requestedIds         ids pedidos (sem lista vazia)
     * @param array<int, int> $classroomByEnrollment turma de cada matrícula que EXISTE (chave = id)
     *
     * @throws NotFoundException     alguma matrícula não existe
     * @throws AccessDeniedException as matrículas são de mais de uma turma
     */
    public static function classroomOf(array $requestedIds, array $classroomByEnrollment): int
    {
        EnrollmentBatchPolicy::assertAllExist(array_values(array_unique($requestedIds)), $classroomByEnrollment);

        $classrooms = array_values(array_unique($classroomByEnrollment));
        if (count($classrooms) !== 1) {
            throw new AccessDeniedException('Matrículas de mais de uma turma.');
        }

        return $classrooms[0];
    }

    /**
     * Chave de comparação do nome (#1518): remove marcas combinantes Unicode (NFD), dobra acentos pré-compostos (NFC),
     * normaliza caixa com `mb_strtolower` (incluindo caracteres fora do ASCII), ignora pontuação/símbolos e colapsa espaços.
     */
    private static function collationKey(string $name): string
    {
        $withoutMarks = preg_replace('/\p{Mn}+/u', '', $name);
        $base = $withoutMarks ?? $name;
        $folded = mb_strtolower(strtr($base, self::foldingTable()), 'UTF-8');
        $withoutPunctuation = preg_replace('/[\p{P}\p{S}]+/u', '', $folded);
        $clean = preg_replace('/\s+/u', ' ', trim($withoutPunctuation ?? $folded));

        return $clean ?? $folded;
    }

    /**
     * @return array<string, string> letra acentuada => letra base (com `ß`, `æ` e `œ` expandidos)
     */
    private static function foldingTable(): array
    {
        /** @var array<string, string>|null $table */
        static $table = null;
        if ($table !== null) {
            return $table;
        }

        $table = ['ß' => 'ss', 'Æ' => 'ae', 'æ' => 'ae', 'Œ' => 'oe', 'œ' => 'oe'];
        foreach (self::ACCENTED_LETTERS as $base => $accented) {
            $characters = preg_split('//u', $accented, -1, PREG_SPLIT_NO_EMPTY);
            if ($characters === false) {
                continue;
            }
            foreach ($characters as $character) {
                $table[$character] = $base;
            }
        }

        return $table;
    }
}
